<?php

namespace App\Modules\Documents\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToOrganization;
use App\Modules\Documents\Domain\TemplateCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plantilla de documento de la clínica. El texto vive en sus versiones: una versión usada nunca se sobrescribe.
 *
 * @property string $id
 * @property string $name
 * @property TemplateCategory $category
 * @property bool $requires_signature
 * @property bool $requires_credential
 * @property bool $is_active
 * @property int $current_version
 */
#[Fillable(['name', 'category', 'requires_signature', 'requires_credential', 'is_active', 'current_version'])]
class DocumentTemplate extends Model
{
    use Auditable, BelongsToOrganization, HasUlids;

    protected function casts(): array
    {
        return ['category' => TemplateCategory::class, 'requires_signature' => 'boolean', 'requires_credential' => 'boolean', 'is_active' => 'boolean', 'current_version' => 'integer'];
    }

    /**
     * @return HasMany<DocumentTemplateVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentTemplateVersion::class, 'template_id');
    }

    public function body(?int $version = null): string
    {
        return (string) $this->versions()->where('version', $version ?? $this->current_version)->value('body');
    }
}
