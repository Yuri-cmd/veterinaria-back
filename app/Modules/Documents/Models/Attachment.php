<?php

namespace App\Modules\Documents\Models;

use App\Core\Audit\Auditable;
use App\Core\Files\ScanResult;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $patient_id
 * @property string|null $encounter_id
 * @property string|null $follow_up_id
 * @property string $category
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property string $sha256
 * @property string $path
 * @property ScanResult $scan_status
 * @property string|null $note
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property CarbonImmutable $created_at
 */
#[Fillable(['patient_id', 'encounter_id', 'follow_up_id', 'category', 'original_name', 'mime', 'size', 'sha256', 'path', 'scan_status', 'note', 'uploaded_by', 'voided_at', 'voided_by', 'void_reason'])]
class Attachment extends Model
{
    use Auditable, BelongsToBranch, BelongsToOrganization, HasUlids;

    /** @var list<string> El nombre y las notas pueden traer datos clínicos. */
    protected array $auditExclude = ['original_name', 'note', 'void_reason'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'scan_status' => ScanResult::class, 'voided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
