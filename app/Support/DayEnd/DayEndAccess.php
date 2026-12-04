<?php

namespace App\Support\DayEnd;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what on Settings → Day-end run. Each button has its own permission, given to a user
 * by a super admin (on this page's Access section, or on Users / Roles). Nobody has any of them
 * until given; super admins pass every check.
 *
 * Companies: a user with day-end-all-companies works for every company and also runs the
 * whole-system jobs (backup, GRN cost check, ledger check…). Anyone else only works with the jobs
 * that can be limited to one company, and only for the companies ticked for them (their own
 * company, the one on their user, always counts).
 */
class DayEndAccess
{
    /**
     * @var array<string, array{label: string, urdu: string, help: string}>
     */
    public const PERMISSIONS = [
        'day-end-view' => ['label' => 'Open the page', 'urdu' => 'صفحہ کھولنا', 'help' => 'See the jobs, their status and the run history. Needed for everything else.'],
        'day-end-run' => ['label' => 'Run a job now', 'urdu' => 'ایک کام ابھی چلانا', 'help' => 'The Run now button on each job, with its days and dates for that run.'],
        'day-end-run-all' => ['label' => 'Run the whole day-end now', 'urdu' => 'پورا ڈے اینڈ ابھی چلانا', 'help' => 'The Run day-end now button: every switched-on step, one after another.'],
        'day-end-manage' => ['label' => 'Change jobs', 'urdu' => 'کام بدلنا', 'help' => 'Edit a job\'s settings and switch it on or off. With all companies: also the start time and the order.'],
        'day-end-add-step' => ['label' => 'Add steps', 'urdu' => 'نیا سٹیپ شامل کرنا', 'help' => 'Add a step or a job at its own time, for example a company\'s own rebuild.'],
        'day-end-delete-step' => ['label' => 'Delete added steps', 'urdu' => 'شامل کیا سٹیپ ختم کرنا', 'help' => 'Delete a step that was added. The jobs carried over from the old schedule can only be switched off.'],
        'day-end-all-companies' => ['label' => 'All companies and system jobs', 'urdu' => 'تمام کمپنیاں اور سسٹم کے کام', 'help' => 'Work for every company and with the whole-system jobs: backup, stock snapshot, GRN cost and ledger checks.'],
    ];

    /**
     * The companies the user may work for, or null for every company.
     *
     * @return list<int>|null
     */
    public static function allowedSupplierIds(User $user): ?array
    {
        if ($user->can('day-end-all-companies')) {
            return null;
        }

        return DB::table('day_end_user_suppliers')->where('user_id', $user->id)->pluck('supplier_id')
            ->push($user->supplier_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * The companies ticked for a user on the Access section (not counting their own company).
     *
     * @return list<int>
     */
    public static function tickedSupplierIds(User $user): array
    {
        return DB::table('day_end_user_suppliers')->where('user_id', $user->id)->pluck('supplier_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<int>  $supplierIds
     */
    public static function syncSuppliers(User $user, array $supplierIds): void
    {
        DB::table('day_end_user_suppliers')->where('user_id', $user->id)->delete();

        $now = now();
        DB::table('day_end_user_suppliers')->insert(array_map(fn (int $id) => [
            'user_id' => $user->id, 'supplier_id' => $id, 'created_at' => $now, 'updated_at' => $now,
        ], array_values(array_unique($supplierIds))));
    }
}
