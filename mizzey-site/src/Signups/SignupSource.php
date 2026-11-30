<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Signups;

defined('ABSPATH') || exit;

use Corex\Access\CorexAbility;
use Corex\Config\Data\CapabilityAwareDataSource;
use Corex\Config\Data\CategorisedDataSource;
use Corex\Config\Data\DataQuery;
use Corex\Config\Data\FieldAwareDataSource;
use Corex\Config\Data\QueryableDataSource;
use Corex\Data\DataField;
use Corex\Data\DataSourceCapabilities;

/**
 * The sign-up list as a data source of CoreX's Data screen, to read only: list, search, filter, sort and one record.
 *
 * It implements neither ExportableDataSource nor WritableDataSource and declares no export, import, change or
 * deletion, so CoreX offers none (the owner's rulings of 4 and 25 November 2026). A ManagedTable is not used: CoreX
 * 0.47.0 gives every managed table its export and deletion, with no way to decline them, and reads it as
 * `{prefix}corex_{name}`, which this table is not. The leave token is not a column.
 *
 * Reading needs CoreX's own `corex_manage_data`, or an administrator, as that screen decides. WooCommerce, Sign-ups
 * stays the staff's screen. Loaded only where corex-config is (SignupData).
 *
 * Register id: HOME-09. See specs/066-stage-2-shop-front, slice 5.
 */
final class SignupSource implements QueryableDataSource, FieldAwareDataSource, CapabilityAwareDataSource, CategorisedDataSource
{
    public const KEY = 'mizzey-signups';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('Sign-ups', 'mizzey-site');
    }

    public function category(): string
    {
        return self::RECORDS;
    }

    /** @return list<array{id:string,label:string}> */
    public function columns(): array
    {
        return array_map(static fn (DataField $field): array => ['id' => $field->key, 'label' => $field->label], $this->fields());
    }

    /** @return list<DataField> */
    public function fields(): array
    {
        $contact = DataField::PERSONAL_CONTACT;
        $none    = DataField::PERSONAL_NONE;
        $fields  = [
            ['email', __('Email address', 'mizzey-site'), DataField::TYPE_EMAIL, $contact],
            ['language', __('Language', 'mizzey-site'), DataField::TYPE_TEXT, $none],
            ['source', __('Where it signed up', 'mizzey-site'), DataField::TYPE_TEXT, $none],
            ['status', __('Status', 'mizzey-site'), DataField::TYPE_TEXT, $none],
            ['consent', __('News and offers', 'mizzey-site'), DataField::TYPE_BOOLEAN, $none],
            ['consent_version', __('Version of the words agreed to', 'mizzey-site'), DataField::TYPE_TEXT, $none],
            ['consent_at', __('Agreed', 'mizzey-site'), DataField::TYPE_DATETIME, $none],
            ['created_at', __('Signed up', 'mizzey-site'), DataField::TYPE_DATETIME, $none],
            ['left_at', __('Left the list', 'mizzey-site'), DataField::TYPE_DATETIME, $none],
            ['welcomed_at', __('Welcome email sent', 'mizzey-site'), DataField::TYPE_DATETIME, $none],
        ];

        return array_map(static fn (array $f): DataField => new DataField(
            key: $f[0],
            label: $f[1],
            type: $f[2],
            required: false,
            nullable: true,
            readOnly: true,
            filterOperators: ['equals'],
            sortable: true,
            personalDataClass: $f[3],
            validation: [],
            importAliases: [],
        ), $fields);
    }

    public function capabilities(): DataSourceCapabilities
    {
        return new DataSourceCapabilities(
            sourceKey: self::KEY,
            read: true,
            query: true,
            schema: false,
            detail: true,
            create: false,
            update: false,
            delete: false,
            bulkUpdate: false,
            bulkDelete: false,
            importDryRun: false,
            importCommit: false,
            exportCsv: false,
            exportXlsx: false,
            migrations: false,
            rollback: false,
            maxPageSize: 100,
            permissionMap: [
                DataSourceCapabilities::READ   => CorexAbility::MANAGE_DATA,
                DataSourceCapabilities::QUERY  => CorexAbility::MANAGE_DATA,
                DataSourceCapabilities::DETAIL => CorexAbility::MANAGE_DATA,
            ],
        );
    }

    /** @return list<array<string,scalar>> */
    public function rows(int $page, int $perPage): array
    {
        return $this->query(DataQuery::from(['page' => $page, 'per_page' => $perPage]));
    }

    public function total(): int
    {
        return $this->count(DataQuery::from([]));
    }

    /** @return list<array<string,scalar>> */
    public function query(DataQuery $query): array
    {
        return array_map([$this, 'shape'], SignupStore::browse($this->ids(), $query->search, $query->filters, $query->sortColumn, $query->sortDir, $query->page, $query->perPage));
    }

    public function count(DataQuery $query): int
    {
        return SignupStore::browseCount($this->ids(), $query->search, $query->filters);
    }

    /** @return array<string,mixed>|null */
    public function record(int $id): ?array
    {
        $record = SignupStore::byId($id);

        return $record === null ? null : $this->shape($record);
    }

    /** Never: rows go through leaving and the personal data eraser. */
    public function delete(int $id): bool
    {
        return false;
    }

    /** @return list<string> */
    private function ids(): array
    {
        return array_column($this->columns(), 'id');
    }

    /**
     * A row as the columns declare it, and nothing else of the record.
     *
     * @param array<string,mixed> $record
     * @return array<string,scalar>
     */
    private function shape(array $record): array
    {
        $row = ['id' => (int) $record['id']];
        foreach ($this->ids() as $id) {
            $row[$id] = (string) ($record[$id] ?? '');
        }

        return $row;
    }
}
