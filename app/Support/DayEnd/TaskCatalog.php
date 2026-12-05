<?php

namespace App\Support\DayEnd;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * The only commands the Day-end run page can schedule or start. The page never takes a command
 * line from the browser: it picks a key from this list and fills in the fields listed here,
 * each of which maps to one argument or option of that command.
 *
 * Field types: bool (a flag), int (a whole number between min and max), date (Y-m-d).
 * A field marked manual_only is offered when running by hand (a date range to repair, a dry
 * run) and never stored on a nightly task.
 *
 * A job marked writes changes data, so the runner holds it in one database transaction: if it
 * breaks half-way (an error, a lost connection), everything it wrote is rolled back and the
 * data stays as it was before the run.
 */
class TaskCatalog
{
    /**
     * @var array<string, array{
     *     command: string,
     *     name: string,
     *     urdu: string,
     *     description: string,
     *     company_scoped: bool,
     *     writes?: bool,
     *     timeout: int,
     *     fields: array<string, array{type: string, label: string, default?: mixed, min?: int, max?: int, argument?: bool, manual_only?: bool, help?: string}>
     * }>
     */
    public const TASKS = [
        'backup' => [
            'command' => 'backup:run',
            'name' => 'Database backup',
            'urdu' => 'ڈیٹا بیس کا بیک اپ',
            'description' => 'Dumps the database to a zip on the backup disk and Google Drive. Runs first, so a copy exists before anything else touches the data.',
            'company_scoped' => false,
            'timeout' => 60,
            'fields' => [
                'only-db' => ['type' => 'bool', 'label' => 'Database only (leave out the app files)', 'default' => true],
            ],
        ],
        'backup-clean' => [
            'command' => 'backup:clean',
            'name' => 'Remove old backups',
            'urdu' => 'پرانے بیک اپ ہٹانا',
            'description' => 'Deletes backups older than the keep rules in config/backup.php (every backup for 7 days, one a day for 16 days, one a week for 8 weeks, one a month for 4 months, one a year for 2 years). Without it backups pile up until the disk or Google Drive is full.',
            'company_scoped' => false,
            'timeout' => 30,
            'fields' => [],
        ],
        // The two settlement repairs run after the backup and before the stock jobs, so the stock history is rebuilt
        // over what they move. They are not held in one transaction: each lifts the journal guard trigger for a
        // moment, and creating a trigger commits any open transaction. Each settlement is moved in its own.
        'redate-reversals' => [
            'command' => 'sales-settlement:redate-reversals',
            'name' => 'Put settlement reversals on the posting date',
            'urdu' => 'سیٹلمنٹ ریورسل کو اصل تاریخ پر لانا',
            'description' => 'Moves the reversal of a reverted settlement onto the date of the posting it undoes, so that day is not counted twice in the cash register and the ledger. Changes nothing when every reversal is already on its date, and skips a closed accounting period.',
            'company_scoped' => false,
            'timeout' => 30,
            'fields' => [
                'dry-run' => ['type' => 'bool', 'label' => 'Dry run (show, do not save)', 'default' => true, 'manual_only' => true],
            ],
        ],
        'align-settlement-journals' => [
            'command' => 'sales-settlement:align-journal-date',
            'name' => 'Put settlement journals on the settlement date',
            'urdu' => 'سیٹلمنٹ جرنل کو سیٹلمنٹ کی تاریخ پر لانا',
            'description' => 'Moves the journal entry of a posted settlement, with its stock and customer rows, onto the settlement date when the date was corrected after posting, so the cash of that day is in the ledger on that day. Changes nothing when every journal is on its date, and skips a closed accounting period.',
            'company_scoped' => false,
            'timeout' => 30,
            'fields' => [
                'dry-run' => ['type' => 'bool', 'label' => 'Dry run (show, do not save)', 'default' => true, 'manual_only' => true],
            ],
        ],
        'inventory-snapshot' => [
            'command' => 'inventory:snapshot',
            'name' => 'Stock snapshot for today',
            'urdu' => 'آج کے اسٹاک کی تصویر',
            'description' => 'Records the warehouse stock as it stands now as today\'s closing snapshot.',
            'company_scoped' => false,
            'writes' => true,
            'timeout' => 30,
            'fields' => [],
        ],
        'snapshot-rebuild' => [
            'command' => 'inventory:snapshots:rebuild',
            'name' => 'Rebuild stock history',
            'urdu' => 'اسٹاک کی تاریخ دوبارہ بنانا',
            'description' => 'Replays the stock ledger over recent days, so a document posted late but dated earlier (a settlement of yesterday posted today) corrects every day it touches. Warehouses and vans.',
            'company_scoped' => true,
            'writes' => true,
            'timeout' => 120,
            'fields' => [
                'days' => ['type' => 'int', 'label' => 'Days to rebuild', 'default' => 90, 'min' => 1, 'max' => 400],
                'with-vans' => ['type' => 'bool', 'label' => 'Include van stock', 'default' => true],
                'include-backdated' => ['type' => 'int', 'label' => 'Reach back for documents posted in the last N days', 'default' => 3, 'min' => 0, 'max' => 60],
                'start_date' => ['type' => 'date', 'label' => 'From date', 'argument' => true, 'manual_only' => true, 'help' => 'Leave empty to use Days to rebuild.'],
                'end_date' => ['type' => 'date', 'label' => 'To date', 'argument' => true, 'manual_only' => true, 'help' => 'Leave empty for today.'],
                'dry-run' => ['type' => 'bool', 'label' => 'Dry run (show, do not save)', 'default' => false, 'manual_only' => true],
            ],
        ],
        'verify-consistency' => [
            'command' => 'inventory:verify-consistency',
            'name' => 'Check stock agrees in all four places',
            'urdu' => 'اسٹاک کی چار جگہوں پر جانچ',
            'description' => 'Checks that the stock ledger, stock by batch, valuation layers and current stock hold the same number. Report only: emails the alert address when they differ.',
            'company_scoped' => true,
            'timeout' => 30,
            'fields' => [],
        ],
        'verify-costs' => [
            'command' => 'inventory:verify-costs',
            'name' => 'Check GRN costs',
            'urdu' => 'جی آر این کی قیمت کی جانچ',
            'description' => 'Checks every GRN line against the cost its receipt, batch and later issues carry. Report only.',
            'company_scoped' => false,
            'timeout' => 30,
            'fields' => [],
        ],
        'reconcile-stock-gl' => [
            'command' => 'accounting:reconcile-stock-gl',
            'name' => 'Stock against the general ledger',
            'urdu' => 'اسٹاک اور جنرل لیجر کا موازنہ',
            'description' => 'Compares Stock In Hand (1151) and Van Stock (1155) in the ledger with the value of the stock. Report only: never posts an entry from here.',
            'company_scoped' => false,
            'timeout' => 30,
            'fields' => [
                'tolerance' => ['type' => 'int', 'label' => 'Ignore gaps up to (Rs)', 'default' => 5000, 'min' => 0, 'max' => 1000000],
            ],
        ],
        'notify-pending' => [
            'command' => 'settlements:notify-pending',
            'name' => 'Email pending settlements',
            'urdu' => 'زیر التوا سیٹلمنٹ کی ای میل',
            'description' => 'Emails, in Urdu, every goods issue dated before today whose sale is not yet posted, to whoever left it and to the admins.',
            'company_scoped' => false,
            'timeout' => 15,
            'fields' => [],
        ],
        'prune-attachment-staging' => [
            'command' => 'settlement-attachments:prune-staging',
            'name' => 'Clear unfinished settlement uploads',
            'urdu' => 'ادھوری اپ لوڈ فائلیں صاف کرنا',
            'description' => 'Deletes settlement uploads left behind by a save that never finished.',
            'company_scoped' => false,
            'timeout' => 15,
            'fields' => [
                'hours' => ['type' => 'int', 'label' => 'Older than (hours)', 'default' => 24, 'min' => 1, 'max' => 720],
            ],
        ],
    ];

    public static function has(string $key): bool
    {
        return isset(self::TASKS[$key]);
    }

    /**
     * @return array{command: string, name: string, urdu: string, description: string, company_scoped: bool, timeout: int, fields: array<string, array<string, mixed>>}
     */
    public static function get(string $key): array
    {
        return self::TASKS[$key];
    }

    /**
     * The fields of a task, without the ones only offered when running by hand.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function storedFields(string $key): array
    {
        return array_filter(self::TASKS[$key]['fields'], fn (array $field) => ! ($field['manual_only'] ?? false));
    }

    /**
     * The stored defaults of a task, as saved on a new one.
     *
     * @return array<string, mixed>
     */
    public static function defaults(string $key): array
    {
        return collect(self::storedFields($key))
            ->filter(fn (array $field) => array_key_exists('default', $field))
            ->map(fn (array $field) => $field['default'])
            ->all();
    }

    /**
     * Validation rules for the fields of a task, keyed by "{$prefix}{field}".
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(string $key, string $prefix, bool $manual): array
    {
        $fields = $manual ? self::TASKS[$key]['fields'] : self::storedFields($key);

        return collect($fields)->mapWithKeys(fn (array $field, string $name) => [
            $prefix.$name => match ($field['type']) {
                'bool' => ['boolean'],
                'int' => ['required', 'integer', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? PHP_INT_MAX)],
                'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                default => ['prohibited'],
            },
        ])->all();
    }

    /**
     * Keep only the known fields of a task, cast to their types. Unknown keys are dropped, so a
     * tampered request cannot slip an option such as --post or --fix onto a command.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function clean(string $key, array $values, bool $manual): array
    {
        $fields = $manual ? self::TASKS[$key]['fields'] : self::storedFields($key);
        $clean = [];

        foreach ($fields as $name => $field) {
            $value = $values[$name] ?? ($field['default'] ?? null);

            $clean[$name] = match ($field['type']) {
                'bool' => (bool) $value,
                'int' => (int) $value,
                'date' => filled($value) ? (string) $value : null,
            };
        }

        return $clean;
    }

    /**
     * The parameters to pass to Artisan::call.
     *
     * @param  array<string, mixed>  $values  Already cleaned.
     * @return array<string, mixed>
     */
    public static function parameters(string $key, array $values, ?int $supplierId): array
    {
        $fields = self::TASKS[$key]['fields'];
        $parameters = [];

        foreach ($values as $name => $value) {
            $field = $fields[$name] ?? null;

            if ($field === null || $value === null || $value === false) {
                continue;
            }

            $parameters[($field['argument'] ?? false) ? $name : '--'.$name] = $value;
        }

        if ($supplierId !== null && self::TASKS[$key]['company_scoped']) {
            $parameters['--supplier_id'] = $supplierId;
        }

        return $parameters;
    }

    /**
     * The command as it would be typed, for the run history.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function commandLine(string $key, array $parameters): string
    {
        $parts = [self::TASKS[$key]['command']];
        $argumentSkipped = false;

        // Arguments go by position when typed: one given after an empty one (a To date without a
        // From date) is shown by name, so it is not read as the earlier one.
        foreach (self::TASKS[$key]['fields'] as $name => $field) {
            if ($field['argument'] ?? false) {
                if (! array_key_exists($name, $parameters)) {
                    $argumentSkipped = true;
                } elseif ($argumentSkipped) {
                    $parameters[$name] = $name.'='.$parameters[$name];
                }
            }
        }

        foreach ($parameters as $name => $value) {
            $parts[] = match (true) {
                ! str_starts_with($name, '--') => (string) $value,
                $value === true => $name,
                default => $name.'='.$value,
            };
        }

        return implode(' ', $parts);
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::TASKS);
    }

    public static function keyRule(): In
    {
        return Rule::in(self::keys());
    }
}
