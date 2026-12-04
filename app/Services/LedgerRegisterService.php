<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\LedgerRegister;
use App\Services\BankRegister\SupplierPaymentBankRegisterSync;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LedgerRegisterService
{
    /**
     * Where the empty bottle security collected in settlements waits until its month-end BS entry.
     */
    public const BOTTLE_SECURITY_PAYABLE_CODE = '2160';

    public function __construct(
        private AccountingService $accountingService,
        private SupplierPaymentBankRegisterSync $bankRegisterSync,
    ) {}

    /**
     * Build and create the journal entry for an opening balance ledger entry.
     *
     * Positive balance: DR 2111 Creditors / CR 3300 Opening Balance Equity
     * Negative balance: DR 3300 Opening Balance Equity / CR 2111 Creditors
     */
    protected function createOpeningBalanceJournalEntry(LedgerRegister $entry): ?JournalEntry
    {
        $entry->loadMissing('supplier');
        $supplierName = $entry->supplier?->supplier_name ?? 'Unknown';
        $openingBalanceAmount = (float) $entry->opening_balance;

        if ($openingBalanceAmount === 0.0) {
            $openingBalanceAmount = (float) $entry->online_amount - (float) $entry->invoice_amount;
        }

        $creditorsAccount = ChartOfAccount::where('account_code', '2111')->first();
        $openingBalanceEquity = ChartOfAccount::where('account_code', '3300')->first();

        if (! $creditorsAccount || ! $openingBalanceEquity) {
            throw new \Exception('Missing GL accounts: Creditors (2111) or Opening Balance Equity (3300).');
        }

        $lines = [];
        $absoluteOpeningBalanceAmount = abs($openingBalanceAmount);

        if ($openingBalanceAmount > 0) {
            $lines[] = ['account_id' => $creditorsAccount->id, 'debit' => $absoluteOpeningBalanceAmount, 'credit' => 0, 'description' => "Opening balance - {$supplierName}", 'cost_center_id' => 1];
            $lines[] = ['account_id' => $openingBalanceEquity->id, 'debit' => 0, 'credit' => $absoluteOpeningBalanceAmount, 'description' => "Opening balance - {$supplierName}", 'cost_center_id' => 1];
        }

        if ($openingBalanceAmount < 0) {
            $lines[] = ['account_id' => $openingBalanceEquity->id, 'debit' => $absoluteOpeningBalanceAmount, 'credit' => 0, 'description' => "Opening balance - {$supplierName}", 'cost_center_id' => 1];
            $lines[] = ['account_id' => $creditorsAccount->id, 'debit' => 0, 'credit' => $absoluteOpeningBalanceAmount, 'description' => "Opening balance - {$supplierName}", 'cost_center_id' => 1];
        }

        if (empty($lines)) {
            throw new \Exception('No non-zero amounts found — nothing to post.');
        }

        $result = $this->accountingService->createJournalEntry([
            'entry_date' => Carbon::parse($entry->transaction_date)->toDateString(),
            'reference' => $entry->document_number ?? "OB-{$entry->id}",
            'description' => "Supplier Opening Balance - {$supplierName}",
            'reference_type' => LedgerRegister::class,
            'reference_id' => $entry->id,
            'lines' => $lines,
            'auto_post' => true,
        ]);

        if ($result['success']) {
            Log::info("Opening balance JE created for ledger register #{$entry->id}: JE #{$result['data']->id}");

            return $result['data'];
        }

        Log::error("Failed to create OB JE for ledger register #{$entry->id}: ".$result['message']);

        return null;
    }

    /**
     * Raise the draft invoice row a posted GRN needs in the supplier Ledger Register.
     *
     * The GRN credits 2142 Stock Received But Not Billed with what the supplier will invoice;
     * this row carries that amount so posting it moves it into Creditors. It is an ordinary
     * draft: every field can be corrected on the register before it is posted.
     * Opening-stock GRNs and GRNs with nothing owed raise none.
     */
    public function createDraftForGrn(GoodsReceiptNote $grn): ?LedgerRegister
    {
        if ($grn->is_opening_stock || ! $grn->journal_entry_id) {
            return null;
        }

        $existing = LedgerRegister::where('goods_receipt_note_id', $grn->id)->first();

        if ($existing) {
            return $existing;
        }

        $invoiceNumber = trim((string) $grn->supplier_invoice_number);
        $documentNumber = $grn->supplier_invoice_number;

        $invoiceRows = $invoiceNumber === '' ? collect() : LedgerRegister::where('supplier_id', $grn->supplier_id)
            ->where('document_type', DocumentType::Dr->value)
            ->where('document_number', $invoiceNumber)
            ->get(['id', 'goods_receipt_note_id']);

        if ($invoiceRows->isNotEmpty()) {
            // The invoice may already have been entered by hand for its full amount; a second row would post it twice.
            if ($invoiceRows->contains(fn (LedgerRegister $row) => $row->goods_receipt_note_id === null)) {
                return null;
            }

            // Raised from another GRN: this is a later part of one invoice delivered in parts (a GRN repeating an
            // invoice is only saved when the user says so). Each part carries what its own GRN left unbilled.
            $documentNumber = "{$invoiceNumber} / {$grn->grn_number}";
        }

        $owed = round((float) DB::table('journal_entry_details as lines')
            ->join('chart_of_accounts as accounts', 'accounts.id', '=', 'lines.chart_of_account_id')
            ->where('lines.journal_entry_id', $grn->journal_entry_id)
            ->where('accounts.account_code', InventoryService::STOCK_RECEIVED_NOT_BILLED_CODE)
            ->sum('lines.credit'), 2);

        if ($owed <= 0) {
            return null;
        }

        $grn->loadMissing('supplier', 'warehouse');

        $entry = LedgerRegister::create([
            'supplier_id' => $grn->supplier_id,
            'transaction_date' => ($grn->supplier_invoice_date ?? $grn->receipt_date)->toDateString(),
            'document_type' => DocumentType::Dr,
            'document_number' => $documentNumber,
            'invoice_amount' => $owed,
            'remarks' => "Auto-created from {$grn->grn_number}".($grn->warehouse ? " ({$grn->warehouse->warehouse_name})" : ''),
            'goods_receipt_note_id' => $grn->id,
        ]);

        LedgerRegister::recalculateBalances($grn->supplier_id);

        return $entry->fresh();
    }

    /**
     * Remove the draft row a GRN raised, when the GRN is reversed. A row that was already
     * posted stays: its journal entry is in the general ledger and is reversed there.
     */
    public function discardDraftForGrn(GoodsReceiptNote $grn): void
    {
        $entry = LedgerRegister::where('goods_receipt_note_id', $grn->id)->whereNull('posted_at')->first();

        if (! $entry) {
            return;
        }

        $entry->delete();
        LedgerRegister::recalculateBalances($grn->supplier_id);
    }

    /**
     * Take back the invoice row a GRN raised when that row was already posted, as part of
     * reversing the GRN: reverse its journal entry (Dr 2142 / Cr 2111) and remove the row, so
     * the supplier statement no longer shows an invoice for goods that were sent back.
     *
     * Only the row raised from this GRN is touched; an invoice entered by hand under the same
     * number is left alone (see InventoryService::grnLedgerRefusal).
     *
     * @throws \RuntimeException when the row's journal entry cannot be reversed
     */
    public function reversePostedInvoiceForGrn(GoodsReceiptNote $grn): void
    {
        $entries = LedgerRegister::where('goods_receipt_note_id', $grn->id)
            ->whereNotNull('posted_at')
            ->get();

        foreach ($entries as $entry) {
            $alreadyReversed = $entry->journal_entry_id
                && JournalEntry::where('reverses_entry_id', $entry->journal_entry_id)->where('status', 'posted')->exists();

            if ($entry->journal_entry_id && ! $alreadyReversed) {
                $result = $this->accountingService->reverseJournalEntry(
                    (int) $entry->journal_entry_id,
                    "REVERSAL: supplier invoice {$entry->document_number} of GRN {$grn->grn_number} reversed with the GRN"
                );

                if (! $result['success']) {
                    throw new \RuntimeException($result['message']);
                }
            }

            $entry->delete();
        }

        if ($entries->isNotEmpty()) {
            LedgerRegister::recalculateBalances($grn->supplier_id);
        }
    }

    /**
     * Post a ledger register entry to the GL.
     *
     * Double-entry per column:
     *   invoice_amount  → DR 2142 Stock Received But Not Billed / CR 2111 Creditors
     *   online_amount   → DR 2111 Creditors             / CR the chosen bank account's ledger
     *   expenses_amount → DR 5210 Admin Expenses        / CR 2111 Creditors
     *   za_amount       → DR 2111 Creditors             / CR 4240 ZA 0.5% Incentive Income
     *   claim_adjust    → DR 2111 Creditors             / CR 1112 Pending Claims Debtors
     *   bottle_security → DR 2160 Empty Bottle Security Payable / CR 2111 Creditors
     *
     * An online amount is paid out of $bankAccount (an active bank account with a ledger); when none is given it
     * falls back to the bank account of 1171 HBL Main Account. The payment also gets its line in the Bank Register.
     *
     * @return array{success: bool, data: ?LedgerRegister, message: string}
     */
    public function postEntry(LedgerRegister $entry, ?BankAccount $bankAccount = null): array
    {
        try {
            DB::beginTransaction();

            if ($entry->isPosted()) {
                throw new \Exception('Entry is already posted.');
            }

            $paysFromBank = $entry->document_type !== DocumentType::Ob && (float) $entry->online_amount > 0;
            $bank = $paysFromBank ? $this->resolvePayingBank($bankAccount) : null;

            if ($entry->document_type === DocumentType::Ob) {
                $journalEntry = $this->createOpeningBalanceJournalEntry($entry);
            } else {
                $accounts = $this->resolveAccounts();
                $accounts['bank'] = $bank?->chart_of_account_id;
                $journalEntry = $this->createJournalEntry($entry, $accounts);
            }

            if (! $journalEntry) {
                throw new \Exception('Failed to create journal entry — check GL account configuration.');
            }

            $entry->update([
                'posted_at' => now(),
                'posted_by' => auth()->id(),
                'journal_entry_id' => $journalEntry->id,
                'bank_account_id' => $bank?->id,
            ]);

            if ($bank) {
                $this->bankRegisterSync->record($entry, $bank, $journalEntry, auth()->id());
            }

            DB::commit();

            return [
                'success' => true,
                'data' => $entry->fresh(),
                'message' => "Ledger entry posted successfully with journal entry #{$journalEntry->id}.",
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to post ledger register entry', [
                'entry_id' => $entry->id,
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return [
                'success' => false,
                'data' => null,
                'message' => 'Failed to post entry: '.$e->getMessage(),
            ];
        }
    }

    /**
     * The bank account an online payment goes out of: the one chosen, else the bank account of 1171 HBL Main.
     */
    protected function resolvePayingBank(?BankAccount $bankAccount): BankAccount
    {
        $bank = $bankAccount ?? BankAccount::query()
            ->whereHas('chartOfAccount', fn ($query) => $query->where('account_code', '1171'))
            ->first();

        if (! $bank) {
            throw new \Exception('Choose the bank account the online amount was paid from.');
        }

        if (! $bank->is_active) {
            throw new \Exception("Bank account {$bank->account_name} is not active.");
        }

        if (! $bank->chart_of_account_id) {
            throw new \Exception("Bank account {$bank->account_name} has no GL account linked to it.");
        }

        return $bank;
    }

    /**
     * Resolve all required GL account IDs by account code.
     *
     * @return array<string, int>
     */
    protected function resolveAccounts(): array
    {
        $codes = ['2111', InventoryService::STOCK_RECEIVED_NOT_BILLED_CODE, '5210', '4240', '1112'];
        $accounts = ChartOfAccount::whereIn('account_code', $codes)->get()->keyBy('account_code');

        $missing = array_filter($codes, fn ($code) => ! $accounts->has($code));
        if (! empty($missing)) {
            throw new \Exception('Missing GL accounts: '.implode(', ', $missing));
        }

        return [
            'creditors' => $accounts['2111']->id,
            'stock_received_not_billed' => $accounts[InventoryService::STOCK_RECEIVED_NOT_BILLED_CODE]->id,
            'admin_expenses' => $accounts['5210']->id,
            'za_incentive_income' => $accounts['4240']->id,
            'pending_claims_debtors' => $accounts['1112']->id,
        ];
    }

    /**
     * Build and create the journal entry lines for a ledger register entry.
     *
     * @param  array<string, int|null>  $accounts
     * @return JournalEntry|null
     */
    protected function createJournalEntry(LedgerRegister $entry, array $accounts)
    {
        $entry->loadMissing('supplier');
        $supplierName = $entry->supplier?->supplier_name ?? 'Unknown';
        $docRef = $entry->document_number ?? "LR-{$entry->id}";
        $lines = [];

        // invoice_amount: DR Stock Received But Not Billed / CR Creditors. The stock itself
        // reached Stock In Hand when its GRN was posted; the invoice only makes it payable.
        if ((float) $entry->invoice_amount > 0) {
            $lines[] = ['account_id' => $accounts['stock_received_not_billed'], 'debit' => (float) $entry->invoice_amount, 'credit' => 0, 'description' => "Invoice from {$supplierName} for stock received", 'cost_center_id' => 1];
            $lines[] = ['account_id' => $accounts['creditors'], 'debit' => 0, 'credit' => (float) $entry->invoice_amount, 'description' => "Stock purchase from {$supplierName}", 'cost_center_id' => 1];
        }

        // online_amount: DR Creditors / CR the bank account it was paid from
        if ((float) $entry->online_amount > 0) {
            if (empty($accounts['bank'])) {
                throw new \Exception('Choose the bank account the online amount was paid from.');
            }

            $lines[] = ['account_id' => $accounts['creditors'], 'debit' => (float) $entry->online_amount, 'credit' => 0, 'description' => "Payment to {$supplierName} via bank", 'cost_center_id' => 1];
            $lines[] = ['account_id' => $accounts['bank'], 'debit' => 0, 'credit' => (float) $entry->online_amount, 'description' => "Payment to {$supplierName} via bank", 'cost_center_id' => 1];
        }

        // expenses_amount: DR Admin Expenses / CR Creditors
        if ((float) $entry->expenses_amount > 0) {
            $lines[] = ['account_id' => $accounts['admin_expenses'], 'debit' => (float) $entry->expenses_amount, 'credit' => 0, 'description' => "Expenses charged by {$supplierName}", 'cost_center_id' => 1];
            $lines[] = ['account_id' => $accounts['creditors'], 'debit' => 0, 'credit' => (float) $entry->expenses_amount, 'description' => "Expenses charged by {$supplierName}", 'cost_center_id' => 1];
        }

        // za_point_five_percent_amount: DR Creditors / CR ZA 0.5% Incentive Income
        if ((float) $entry->za_point_five_percent_amount > 0) {
            $lines[] = ['account_id' => $accounts['creditors'], 'debit' => (float) $entry->za_point_five_percent_amount, 'credit' => 0, 'description' => "ZA 0.5% incentive from {$supplierName}", 'cost_center_id' => 1];
            $lines[] = ['account_id' => $accounts['za_incentive_income'], 'debit' => 0, 'credit' => (float) $entry->za_point_five_percent_amount, 'description' => "ZA 0.5% incentive from {$supplierName}", 'cost_center_id' => 1];
        }

        // claim_adjust_amount: DR Creditors / CR Pending Claims Debtors (or reverse if negative)
        if ((float) $entry->claim_adjust_amount != 0) {
            $absAmount = abs((float) $entry->claim_adjust_amount);
            if ((float) $entry->claim_adjust_amount > 0) {
                $lines[] = ['account_id' => $accounts['creditors'], 'debit' => $absAmount, 'credit' => 0, 'description' => "Claim adjustment from {$supplierName}", 'cost_center_id' => 1];
                $lines[] = ['account_id' => $accounts['pending_claims_debtors'], 'debit' => 0, 'credit' => $absAmount, 'description' => "Claim adjustment from {$supplierName}", 'cost_center_id' => 1];
            } else {
                $lines[] = ['account_id' => $accounts['pending_claims_debtors'], 'debit' => $absAmount, 'credit' => 0, 'description' => "Claim adjustment from {$supplierName}", 'cost_center_id' => 1];
                $lines[] = ['account_id' => $accounts['creditors'], 'debit' => 0, 'credit' => $absAmount, 'description' => "Claim adjustment from {$supplierName}", 'cost_center_id' => 1];
            }
        }

        // bottle_security_amount (document type BS): the month's empty bottle security that salesmen
        // collected for this supplier moves from Empty Bottle Security Payable to Creditors.
        // DR Empty Bottle Security Payable / CR Creditors
        if ((float) $entry->bottle_security_amount > 0) {
            $bottleSecurityPayable = ChartOfAccount::where('account_code', self::BOTTLE_SECURITY_PAYABLE_CODE)->value('id');
            if (! $bottleSecurityPayable) {
                throw new \Exception('Missing GL account: '.self::BOTTLE_SECURITY_PAYABLE_CODE.' Empty Bottle Security Payable. Run php artisan migrate.');
            }

            $lines[] = ['account_id' => $bottleSecurityPayable, 'debit' => (float) $entry->bottle_security_amount, 'credit' => 0, 'description' => "Empty bottle security collected for {$supplierName}", 'cost_center_id' => 1];
            $lines[] = ['account_id' => $accounts['creditors'], 'debit' => 0, 'credit' => (float) $entry->bottle_security_amount, 'description' => "Empty bottle security payable to {$supplierName}", 'cost_center_id' => 1];
        }

        if (empty($lines)) {
            throw new \Exception('No non-zero amounts found — nothing to post.');
        }

        $result = $this->accountingService->createJournalEntry([
            'entry_date' => Carbon::parse($entry->transaction_date)->toDateString(),
            'reference' => $docRef,
            'description' => "Ledger Register - {$supplierName} ({$docRef})",
            'reference_type' => LedgerRegister::class,
            'reference_id' => $entry->id,
            'lines' => $lines,
            'auto_post' => true,
        ]);

        if ($result['success']) {
            Log::info("Journal entry created for ledger register #{$entry->id}: JE #{$result['data']->id}");

            return $result['data'];
        }

        Log::error("Failed to create JE for ledger register #{$entry->id}: ".$result['message']);

        return null;
    }
}
