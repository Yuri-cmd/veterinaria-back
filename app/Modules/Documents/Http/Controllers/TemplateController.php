<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Documents\Domain\TemplateCategory;
use App\Modules\Documents\Http\Requests\TemplateBranchRequest;
use App\Modules\Documents\Http\Requests\TemplateRequest;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\DocumentTemplateVariant;
use App\Modules\Organization\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Plantillas de documentos. Cambiar el texto crea una versión; los documentos ya hechos conservan la suya. */
class TemplateController extends Controller
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function index(): JsonResponse
    {
        $rows = DocumentTemplate::query()->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn (DocumentTemplate $row): array => $this->shape($row))->all()]);
    }

    public function store(TemplateRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->assertVaccinesPlaceholder(TemplateCategory::from((string) $data['category']), (string) $data['body']);
        $template = DB::transaction(function () use ($data): DocumentTemplate {
            $template = DocumentTemplate::query()->create([...array_diff_key($data, ['body' => 1]), 'current_version' => 1]);
            $template->versions()->create(['version' => 1, 'body' => trim((string) $data['body']), 'created_by' => Auth::id()]);

            return $template->refresh();
        });

        return response()->json(['data' => $this->shape($template)], 201);
    }

    public function update(TemplateRequest $request, string $template): JsonResponse
    {
        $row = DocumentTemplate::query()->findOrFail($template);
        $data = $request->validated();
        $this->assertVaccinesPlaceholder(
            isset($data['category']) ? TemplateCategory::from((string) $data['category']) : $row->category,
            (string) ($data['body'] ?? $row->body()),
        );
        DB::transaction(function () use ($row, $data): void {
            $row->fill(array_diff_key($data, ['body' => 1]));
            if (isset($data['body']) && trim((string) $data['body']) !== $row->body()) {
                DocumentTemplate::query()->whereKey($row->id)->lockForUpdate()->first();
                $row->current_version = $row->nextVersion();
                $row->versions()->create(['version' => $row->current_version, 'body' => trim((string) $data['body']), 'created_by' => Auth::id()]);
            }
            $row->save();
        });

        return response()->json(['data' => $this->shape($row)]);
    }

    /** Texto propio de una sede. Guardar otro texto crea una versión; los documentos ya hechos conservan la suya. */
    public function saveForBranch(TemplateBranchRequest $request, string $template, string $branch): JsonResponse
    {
        $row = DocumentTemplate::query()->findOrFail($template);
        $this->assertBranch($branch);
        $body = trim((string) $request->validated('body'));
        $this->assertVaccinesPlaceholder($row->category, $body);

        DB::transaction(function () use ($row, $branch, $body): void {
            DocumentTemplate::query()->whereKey($row->id)->lockForUpdate()->first();
            $variant = $row->variants()->where('branch_id', $branch)->first();
            if ($variant !== null && $row->body($variant->current_version) === $body) {
                return;
            }
            $version = $row->nextVersion();
            $row->versions()->create(['version' => $version, 'body' => $body, 'created_by' => Auth::id()]);
            $variant === null
                ? $row->variants()->create(['branch_id' => $branch, 'current_version' => $version])
                : $variant->update(['current_version' => $version]);
        });

        return response()->json(['data' => $this->shape($row)]);
    }

    public function useGeneral(string $template, string $branch): JsonResponse
    {
        $row = DocumentTemplate::query()->findOrFail($template);
        $this->assertBranch($branch);
        $row->variants()->where('branch_id', $branch)->first()?->delete();

        return response()->json(['data' => $this->shape($row)]);
    }

    private function assertVaccinesPlaceholder(TemplateCategory $category, string $body): void
    {
        if ($category === TemplateCategory::Vaccination && ! str_contains($body, '{{vacunas}}')) {
            throw ValidationException::withMessages(['body' => ['Un certificado de vacunación lleva {{vacunas}} donde van las vacunas del carné.']]);
        }
    }

    /** La sede debe ser de la clínica y de las que el usuario tiene asignadas. */
    private function assertBranch(string $branchId): void
    {
        $allowed = $this->tenant->allowedBranchIds();
        abort_unless(Branch::query()->whereKey($branchId)->exists() && ($allowed === null || in_array($branchId, $allowed, true)), 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(DocumentTemplate $template): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'category' => $template->category->value,
            'category_label' => $template->category->label(),
            'requires_signature' => $template->requires_signature,
            'requires_credential' => $template->requires_credential,
            'is_active' => $template->is_active,
            'version' => $template->current_version,
            'body' => $template->body(),
            'variants' => $template->variants()->get()->map(fn (DocumentTemplateVariant $variant): array => [
                'branch_id' => $variant->branch_id, 'version' => $variant->current_version, 'body' => $template->body($variant->current_version),
            ])->values()->all(),
        ];
    }
}
