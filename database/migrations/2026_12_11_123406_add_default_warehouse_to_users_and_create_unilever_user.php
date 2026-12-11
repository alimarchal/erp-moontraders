<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** The Unilever KPO login this migration creates. The email is the login and cannot be changed on screen. */
    private const UNILEVER_USER_EMAIL = 'unilever.kpo@moontraders.local';

    /** The user whose roles and permissions the Unilever KPO gets (a supplier KPO). */
    private const TEMPLATE_USER_ID = 5;

    /**
     * A user's default warehouse is picked for them on new GRNs and GRN imports. The Unilever KPO user is
     * created linked to Unilever, with Warehouse I as default and the same roles and permissions as the
     * template KPO. It is created with a random password: an admin sets it on Settings → Users → Edit.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('default_warehouse_id')->nullable()->after('supplier_id')->constrained('warehouses')->nullOnDelete();
        });

        $supplierId = DB::table('suppliers')->where('supplier_name', 'Unilever Pakistan')->value('id');

        if (! $supplierId || DB::table('users')->where('email', self::UNILEVER_USER_EMAIL)->exists()) {
            return;
        }

        $warehouseId = DB::table('warehouses')->where('warehouse_name', 'Warehouse - I')->value('id')
            ?? DB::table('warehouses')->orderBy('id')->value('id');

        $userId = DB::table('users')->insertGetId([
            'name' => 'UNILEVER KPO',
            'designation' => 'KPO',
            'supplier_id' => $supplierId,
            'default_warehouse_id' => $warehouseId,
            'email' => self::UNILEVER_USER_EMAIL,
            'password' => Hash::make(Str::password(32)),
            'is_super_admin' => 'No',
            'is_active' => 'Yes',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $userModel = 'App\\Models\\User';

        foreach (['model_has_roles' => 'role_id', 'model_has_permissions' => 'permission_id'] as $table => $key) {
            $grants = DB::table($table)
                ->where('model_type', $userModel)
                ->where('model_id', self::TEMPLATE_USER_ID)
                ->pluck($key);

            DB::table($table)->insert($grants->map(fn ($id) => [$key => $id, 'model_type' => $userModel, 'model_id' => $userId])->all());
        }

        app()['cache']->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        $userId = DB::table('users')->where('email', self::UNILEVER_USER_EMAIL)->value('id');

        if ($userId) {
            DB::table('model_has_roles')->where('model_type', 'App\\Models\\User')->where('model_id', $userId)->delete();
            DB::table('model_has_permissions')->where('model_type', 'App\\Models\\User')->where('model_id', $userId)->delete();
            DB::table('users')->where('id', $userId)->delete();
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_warehouse_id');
        });
    }
};
