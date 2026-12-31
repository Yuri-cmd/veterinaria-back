<?php

namespace App\Modules\Imports\Application;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use App\Core\Tenancy\TenantContext;
use App\Modules\Imports\Domain\ImportType;
use App\Modules\Imports\Domain\RowRejected;
use App\Modules\Imports\Domain\RowSkipped;
use App\Modules\Imports\Models\ImportBatch;
use App\Modules\Imports\Models\ImportRecord;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La simulación y la importación son el mismo recorrido: la simulación lo hace dentro de una transacción que se
 * deshace, así lo que anuncia es lo que después pasa. Cada fila va en su propio punto de guardado: la que falla no
 * arrastra a las demás.
 */
final class RunImport
{
    public const READY = 'ready';

    public const SKIPPED = 'skipped';

    public const ERROR = 'error';

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly RowImporter $rows,
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{rows: list<array{row: int, status: string, message: string|null, label: string}>, ready: int, skipped: int, errors: int}
     */
    public function preview(ImportType $type, string $path, string $userId): array
    {
        $rows = $this->rows($type, $path);
        DB::beginTransaction();
        try {
            return $this->process($type, $rows, $userId)['report'];
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @return array{batch: ImportBatch, report: array{rows: list<array{row: int, status: string, message: string|null, label: string}>, ready: int, skipped: int, errors: int}}
     */
    public function commit(ImportType $type, string $path, string $fileName, string $userId): array
    {
        $rows = $this->rows($type, $path);

        return DB::transaction(function () use ($type, $rows, $fileName, $userId): array {
            ['report' => $report, 'created' => $created] = $this->process($type, $rows, $userId);
            if ($created === []) {
                throw new ApiProblem(422, 'No hay ninguna fila que se pueda importar. Revisa el detalle de la simulación.', 'nothing_to_import');
            }

            $batch = ImportBatch::query()->create([
                'branch_id' => $type->needsBranch() ? $this->tenant->branchId() : null,
                'type' => $type,
                'file_name' => mb_substr($fileName, 0, 200),
                'status' => ImportBatch::IMPORTED,
                'imported_count' => $report['ready'],
                'skipped_count' => $report['skipped'],
                'error_count' => $report['errors'],
                'created_by' => $userId,
            ]);
            foreach ($created as $record) {
                ImportRecord::query()->create(['batch_id' => $batch->id, ...$record]);
            }
            $this->audit->record('import.completed', 'import_batch', $batch->id, null, ['type' => $type->value, 'imported' => $report['ready']]);

            return ['batch' => $batch, 'report' => $report];
        });
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function rows(ImportType $type, string $path): array
    {
        if ($type->needsBranch() && $this->tenant->branchId() === null) {
            throw new ApiProblem(422, 'Elige la sede activa: ahí quedarán los datos importados.', 'branch_required');
        }

        return $this->reader->read($path, $type);
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array{report: array{rows: list<array{row: int, status: string, message: string|null, label: string}>, ready: int, skipped: int, errors: int}, created: list<array{row_number: int, entity_type: string, entity_id: string}>}
     */
    private function process(ImportType $type, array $rows, string $userId): array
    {
        $result = [];
        $created = [];
        $counts = [self::READY => 0, self::SKIPPED => 0, self::ERROR => 0];
        foreach ($rows as $number => $row) {
            $status = self::READY;
            $message = null;
            try {
                ['entity_type' => $entity, 'entity_id' => $id, 'warning' => $message] = DB::transaction(fn (): array => $this->rows->import($type, $row, $userId));
                $created[] = ['row_number' => $number, 'entity_type' => $entity, 'entity_id' => $id];
            } catch (RowSkipped $skip) {
                [$status, $message] = [self::SKIPPED, $skip->getMessage()];
            } catch (ValidationException $invalid) {
                [$status, $message] = [self::ERROR, implode(' ', array_merge(...array_values($invalid->errors())))];
            } catch (ApiProblem $problem) {
                // Un posible duplicado no se decide solo: queda fuera para revisarlo y registrarlo a mano.
                $status = $problem->problemCode === 'possible_duplicates' ? self::SKIPPED : self::ERROR;
                $message = $problem->getMessage();
            } catch (RowRejected $rejected) {
                [$status, $message] = [self::ERROR, $rejected->getMessage()];
            } catch (ModelNotFoundException) {
                [$status, $message] = [self::ERROR, 'Un dato relacionado no existe.'];
            }
            $counts[$status]++;
            $result[] = ['row' => $number, 'status' => $status, 'message' => $message, 'label' => $this->label($type, $row)];
        }

        return [
            'report' => ['rows' => $result, 'ready' => $counts[self::READY], 'skipped' => $counts[self::SKIPPED], 'errors' => $counts[self::ERROR]],
            'created' => $created,
        ];
    }

    /**
     * @param  array<string, string>  $row
     */
    private function label(ImportType $type, array $row): string
    {
        $parts = match ($type) {
            ImportType::Clients => [$row['nombre'] ?? '', $row['numero_documento'] ?? ''],
            ImportType::Patients => [$row['nombre'] ?? '', $row['documento_titular'] ?? ''],
            ImportType::Vaccinations => [$row['paciente'] ?? '', $row['producto'] ?? ''],
            ImportType::Appointments => [$row['paciente'] ?? '', trim(($row['fecha'] ?? '').' '.($row['hora'] ?? ''))],
        };

        return implode(' · ', array_filter($parts));
    }
}
