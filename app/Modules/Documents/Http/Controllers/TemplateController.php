<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Http\Requests\TemplateRequest;
use App\Modules\Documents\Models\DocumentTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Plantillas de documentos. Cambiar el texto crea una versión; los documentos ya hechos conservan la suya. */
class TemplateController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = DocumentTemplate::query()->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn (DocumentTemplate $row): array => $this->shape($row))->all()]);
    }

    public function store(TemplateRequest $request): JsonResponse
    {
        $data = $request->validated();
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
        DB::transaction(function () use ($row, $data): void {
            $row->fill(array_diff_key($data, ['body' => 1]));
            if (isset($data['body']) && trim((string) $data['body']) !== $row->body()) {
                $row->current_version++;
                $row->versions()->create(['version' => $row->current_version, 'body' => trim((string) $data['body']), 'created_by' => Auth::id()]);
            }
            $row->save();
        });

        return response()->json(['data' => $this->shape($row)]);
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
        ];
    }
}
