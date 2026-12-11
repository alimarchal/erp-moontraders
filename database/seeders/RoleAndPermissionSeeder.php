<?php

namespace Database\Seeders;

use App\Services\BankRegister\BankRegisterPermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Define groups and their permissions
        $permissions = [
            // Access Control
            'user' => ['list', 'create', 'edit', 'delete', 'bulk-update'],
            'role' => ['list', 'create', 'edit', 'delete', 'sync'],
            'permission' => ['list', 'create', 'edit', 'delete'],
            // Settings → Day-end run: given to no role, only by hand
            'day-end' => ['view', 'run', 'run-all', 'manage', 'add-step', 'delete-step', 'all-companies'],

            // Accounting
            'accounting' => ['view', 'manage', 'post', 'reverse'],
            'accounting-period' => ['list', 'create', 'edit', 'delete', 'close', 'open'],
            'chart-of-account' => ['list', 'create', 'edit', 'delete'],
            'journal-entry' => ['list', 'create', 'edit', 'delete', 'post', 'reverse'],
            'account-type' => ['list', 'create', 'edit', 'delete'],
            'currency' => ['list', 'create', 'edit', 'delete'],
            'cost-center' => ['list', 'create', 'edit', 'delete'],
            'bank-account' => ['list', 'create', 'edit', 'delete'],
            'tax' => ['list', 'create', 'edit', 'delete', 'manage-mapping'],

            // Business Entities
            'company' => ['list', 'create', 'edit', 'delete'],
            'supplier' => ['list', 'create', 'edit', 'delete'],
            'customer' => ['list', 'create', 'edit', 'delete'],
            'employee' => ['list', 'create', 'edit', 'delete'],

            // Inventory & Production
            'opening-stock' => ['create'],
            'opening-customer-balance' => ['list', 'create', 'edit', 'delete', 'post'],
            'goods-receipt-note' => ['list', 'create', 'edit', 'delete', 'post', 'reverse', 'import', 'view-own', 'view-all'],
            'goods-issue' => ['list', 'create', 'edit', 'delete', 'post', 'reverse', 'view-own', 'view-all', 'carton-entry'],
            'stock-transfer' => ['list', 'create', 'edit', 'delete', 'post'],
            'stock-adjustment' => ['list', 'create', 'edit', 'delete', 'post'],
            'product-recall' => ['list', 'create', 'edit', 'delete', 'post', 'cancel'],
            'warehouse' => ['list', 'create', 'edit', 'delete'],
            'warehouse-type' => ['list', 'create', 'edit', 'delete'],
            'product' => ['list', 'create', 'edit', 'delete'],
            'category' => ['list', 'create', 'edit', 'delete'],
            'uom' => ['list', 'create', 'edit', 'delete'],

            // Sales & Distribution
            'sales-settlement' => ['list', 'create', 'edit', 'delete', 'post', 'revert', 'view-own', 'view-all'],
            'vehicle' => ['list', 'create', 'edit', 'delete'],
            'promotional-campaign' => ['list', 'create', 'edit', 'delete'],
            'claim-register' => ['list', 'create', 'edit', 'delete', 'post'],
            'expense-detail' => ['list', 'create', 'edit', 'delete', 'post'],
            'expense-voucher' => ['list', 'create', 'edit', 'delete', 'approve', 'print', 'reverse'],
            'category-revenue' => ['list', 'create', 'edit', 'delete'],
            'revenue-detail' => ['create', 'edit', 'delete', 'post'],
            'profit-category' => ['list', 'create', 'edit', 'delete'],
            'profit-after-category' => ['create', 'edit', 'delete', 'post'],
            'ticket' => ['list', 'create', 'edit', 'delete', 'approve'],
            'company-target' => ['list', 'create', 'edit', 'delete'],

            // Employee Salary Management
            'employee-salary' => ['list', 'create', 'edit', 'delete'],
            'employee-salary-transaction' => ['list', 'create', 'edit', 'delete', 'post'],

            // Reports - Financial (granular per report)
            'report-financial' => ['general-ledger', 'trial-balance', 'account-balances', 'balance-sheet', 'income-statement'],

            // Reports - Sales (granular per report)
            'report-sales' => ['daily-sales', 'credit-sales', 'fmr-amr-comparison', 'settlement', 'goods-issue', 'roi', 'scheme-discount', 'shop-list', 'sku-rates', 'vehicle', 'trade-offer-dashboard', 'trade-offer-dashboard-all-companies', 'commercial-domestic'],

            // Reports - Inventory (granular per report)
            'report-inventory' => ['daily-stock-register', 'salesman-stock-register', 'inventory-ledger', 'van-stock-batch', 'van-stock-ledger'],

            // Reports - Audit & Operational (granular per report)
            'report-audit' => ['cash-detail', 'cash-detail-all-companies', 'cash-collection-distributor', 'cash-collection-distributor-all-companies', 'cheque-register-all-companies', 'custom-settlement', 'creditors-ledger', 'customer-account-statement', 'customer-balances', 'claim-register', 'expense-detail', 'revenue-detail', 'profit-after-category', 'advance-tax', 'percentage-expense', 'ledger-register', 'ledger-register-manage', 'ledger-register-post', 'invoice-summary', 'invoice-summary-manage', 'opening-customer-balance', 'investment-summary', 'daily-business-summary', 'daily-business-summary-all-companies', 'company-target-summary', 'advance-tax-customer-summary', 'sku-fmr-amr', 'stock-availability', 'product-price-change-log'],

            // Settings & Navigation
            'setting' => ['view', 'update'],
            'inventory' => ['view'],
        ];

        $allPermissionNames = [];
        foreach ($permissions as $group => $actions) {
            foreach ($actions as $action) {
                $name = "{$group}-{$action}";
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                $allPermissionNames[] = $name;
            }
        }

        foreach (BankRegisterPermissions::all() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $allPermissionNames[] = $name;
        }

        // Create roles and assign permissions

        // Super Admin: Gets everything
        $superAdminRole = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $superAdminRole->syncPermissions(Permission::all());

        // Admin: Most things
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions(array_filter($allPermissionNames, function ($name) {
            if (str_starts_with($name, 'day-end-')) {
                return false;
            }

            return ! str_contains($name, 'delete')
                || str_contains($name, 'journal-entry')
                || str_starts_with($name, 'category-revenue-')
                || str_starts_with($name, 'revenue-detail-')
                || str_starts_with($name, 'profit-category-')
                || str_starts_with($name, 'profit-after-category-')
                || str_starts_with($name, 'ticket-')
                || str_starts_with($name, 'company-target-');
        }));

        // Company (supplier) user: raises, edits and deletes tickets, never approves them.
        // Also created by the tickets migration so production does not need to run this seeder.
        Role::firstOrCreate(['name' => 'company-user', 'guard_name' => 'web'])
            ->givePermissionTo(['ticket-list', 'ticket-create', 'ticket-edit', 'ticket-delete']);

        // Accountant
        $accountantRole = Role::firstOrCreate(['name' => 'accountant', 'guard_name' => 'web']);
        $accountantRole->syncPermissions([
            'accounting-view',
            'accounting-manage',
            'accounting-post',
            'accounting-period-list',
            'accounting-period-open',
            'chart-of-account-list',
            'chart-of-account-create',
            'chart-of-account-edit',
            'journal-entry-list',
            'journal-entry-create',
            'journal-entry-edit',
            'journal-entry-post',
            'account-type-list',
            'currency-list',
            'cost-center-list',
            'bank-account-list',
            'tax-list',
            'supplier-list',
            'customer-list',
            'claim-register-list',
            'claim-register-create',
            'employee-salary-transaction-list',
            'employee-salary-transaction-create',
            'employee-salary-transaction-post',
            'report-financial-general-ledger',
            'report-financial-trial-balance',
            'report-financial-account-balances',
            'report-financial-balance-sheet',
            'report-financial-income-statement',
            'report-audit-ledger-register',
            'report-audit-ledger-register-manage',
            'report-audit-ledger-register-post',
            'report-audit-invoice-summary',
            'report-audit-invoice-summary-manage',
            'setting-view',
        ]);

        // Bank Statement Register: accountant is the maker; checker, senior approver and auditor are separate roles.
        $accountantRole->givePermissionTo(BankRegisterPermissions::grantsFor('accountant'));
        foreach (['bank-checker', 'bank-senior-approver', 'auditor'] as $bankRoleName) {
            Role::firstOrCreate(['name' => $bankRoleName, 'guard_name' => 'web'])
                ->syncPermissions(BankRegisterPermissions::grantsFor($bankRoleName));
        }

        // Inventory Manager
        $inventoryManagerRole = Role::firstOrCreate(['name' => 'inventory-manager', 'guard_name' => 'web']);
        $inventoryManagerRole->syncPermissions([
            'goods-receipt-note-list',
            'goods-receipt-note-create',
            'goods-receipt-note-edit',
            'goods-receipt-note-post',
            'goods-receipt-note-view-all',
            'goods-issue-list',
            'goods-issue-create',
            'goods-issue-edit',
            'goods-issue-post',
            'goods-issue-view-all',
            'stock-transfer-list',
            'stock-transfer-create',
            'stock-transfer-edit',
            'stock-transfer-post',
            'stock-adjustment-list',
            'stock-adjustment-create',
            'stock-adjustment-post',
            'product-recall-list',
            'product-recall-create',
            'product-recall-edit',
            'warehouse-list',
            'product-list',
            'uom-list',
            'report-inventory-daily-stock-register',
            'report-inventory-salesman-stock-register',
            'report-inventory-inventory-ledger',
            'report-inventory-van-stock-batch',
            'report-inventory-van-stock-ledger',
            'report-audit-product-price-change-log',
            'inventory-view',
            'supplier-list',
            'customer-list',
            'setting-view',
        ]);

        // Sales Manager
        $salesManagerRole = Role::firstOrCreate(['name' => 'sales-manager', 'guard_name' => 'web']);
        $salesManagerRole->syncPermissions([
            'sales-settlement-list',
            'sales-settlement-create',
            'sales-settlement-edit',
            'sales-settlement-post',
            'sales-settlement-view-own',
            'customer-list',
            'customer-create',
            'customer-edit',
            'vehicle-list',
            'promotional-campaign-list',
            'report-sales-daily-sales',
            'report-sales-credit-sales',
            'report-sales-fmr-amr-comparison',
            'report-sales-settlement',
            'report-sales-goods-issue',
            'report-sales-roi',
            'report-sales-scheme-discount',
            'report-sales-shop-list',
            'report-sales-sku-rates',
            'report-audit-sku-fmr-amr',
        ]);

        // User: No default permissions — super admin assigns individually
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    }
}
