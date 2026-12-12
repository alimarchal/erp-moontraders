<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Shop balance transfers between salesmen, and goods taken back from a shop.
 *
 * - customer_balance_transfers: one row per transfer, pointing at the "out" row on the old
 *   salesman's account and the "in" row on the new one (both customer_employee_account_transactions).
 * - stock_adjustments gains the goods_return type, the shop and salesman whose credit it reduces,
 *   the sale value and the account row it wrote; its lines keep the rate the goods were valued at.
 */
return new class extends Migration
{
    private const OLD_TYPES = ['damage', 'theft', 'count_variance', 'expiry', 'recall', 'other'];

    /** @var array<int, string> */
    private array $permissions = ['customer-balance-transfer-list', 'customer-balance-transfer-create'];

    public function up(): void
    {
        Schema::create('customer_balance_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_number')->nullable()->unique();
            $table->date('transfer_date')->index();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('from_employee_id')->constrained('employees');
            $table->foreignId('to_employee_id')->constrained('employees');
            $table->foreignId('from_account_id')->constrained('customer_employee_accounts');
            $table->foreignId('to_account_id')->constrained('customer_employee_accounts');
            $table->decimal('amount', 15, 2);
            $table->boolean('is_full_balance')->default(false);
            $table->decimal('from_balance_before', 15, 2);
            $table->text('reason');
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->foreignId('out_transaction_id')->nullable()->constrained('customer_employee_account_transactions')->nullOnDelete();
            $table->foreignId('in_transaction_id')->nullable()->constrained('customer_employee_account_transactions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->setAdjustmentTypes([...self::OLD_TYPES, 'goods_return']);

        Schema::table('stock_adjustments', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('product_recall_id')->constrained('customers')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->after('customer_id')->constrained('employees')->nullOnDelete();
            $table->decimal('sale_value', 15, 2)->nullable()->after('employee_id');
            $table->foreignId('customer_transaction_id')->nullable()->after('sale_value')
                ->constrained('customer_employee_account_transactions')->nullOnDelete();
        });

        Schema::table('stock_adjustment_items', function (Blueprint $table) {
            $table->decimal('sale_rate', 15, 2)->nullable()->after('adjustment_value');
        });

        $this->seedPermissions();
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('name', $this->permissions)->where('guard_name', 'web')->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        Schema::table('stock_adjustment_items', fn (Blueprint $table) => $table->dropColumn('sale_rate'));

        Schema::table('stock_adjustments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_transaction_id');
            $table->dropConstrainedForeignId('employee_id');
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('sale_value');
        });

        DB::table('stock_adjustments')->where('adjustment_type', 'goods_return')->update(['adjustment_type' => 'other']);
        $this->setAdjustmentTypes(self::OLD_TYPES);

        Schema::dropIfExists('customer_balance_transfers');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * @param  array<int, string>  $types
     */
    private function setAdjustmentTypes(array $types): void
    {
        $list = "'".implode("','", $types)."'";

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_adjustments DROP CONSTRAINT IF EXISTS stock_adjustments_adjustment_type_check');
            DB::statement("ALTER TABLE stock_adjustments ADD CONSTRAINT stock_adjustments_adjustment_type_check CHECK (adjustment_type IN ({$list}))");
        } elseif (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE stock_adjustments MODIFY COLUMN adjustment_type ENUM({$list}) NOT NULL DEFAULT 'count_variance'");
        }
    }

    private function seedPermissions(): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore(collect($this->permissions)->map(fn (string $name) => [
            'name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now,
        ])->all());

        $permissionIds = DB::table('permissions')->whereIn('name', $this->permissions)->where('guard_name', 'web')->pluck('id');
        $roleIds = DB::table('roles')->whereIn('name', ['super-admin', 'admin'])->where('guard_name', 'web')->pluck('id');

        DB::table('role_has_permissions')->insertOrIgnore($roleIds->flatMap(fn ($roleId) => $permissionIds->map(fn ($permissionId) => [
            'permission_id' => $permissionId, 'role_id' => $roleId,
        ]))->all());

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
