<?php

namespace App\Core\Catalogs;

use App\Core\Http\ApiProblem;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Lectura y mantenimiento de catálogos para la organización activa: los del sistema más los propios; si la
 * organización tiene uno con el mismo código, el suyo manda (así puede renombrar o desactivar uno del sistema).
 */
final class Catalogs
{
    /**
     * @return Collection<int, CatalogItem>
     */
    public function items(string $catalog, ?string $parentCode = null, bool $includeInactive = false): Collection
    {
        CatalogDefinition::get($catalog);

        return CatalogItem::query()
            ->where('catalog', $catalog)
            ->when($parentCode !== null, fn ($query) => $query->where('parent_code', $parentCode))
            ->orderByRaw('organization_id is null')
            ->get()
            ->unique('code')
            ->filter(fn (CatalogItem $item): bool => $includeInactive || $item->is_active)
            ->sortBy([['sort_order', 'asc'], ['name', 'asc']])
            ->values();
    }

    /** Elemento vigente para la organización activa (el propio si existe), activo o no. */
    public function find(string $catalog, string $code): ?CatalogItem
    {
        return CatalogItem::query()
            ->where('catalog', $catalog)
            ->where('code', $code)
            ->orderByRaw('organization_id is null')
            ->first();
    }

    public function isValid(string $catalog, string $code, ?string $parentCode = null): bool
    {
        $item = $this->find($catalog, $code);

        return $item !== null && $item->is_active && ($parentCode === null || $item->parent_code === $parentCode);
    }

    /**
     * @param  array{code: string, name: string, parent_code?: string|null, sort_order?: int}  $data
     */
    public function create(string $catalog, array $data): CatalogItem
    {
        $definition = $this->editable($catalog);

        if ($this->find($catalog, $data['code']) !== null) {
            throw ValidationException::withMessages(['code' => ['Ya existe un elemento con ese código.']]);
        }
        $this->assertParent($definition, $data['parent_code'] ?? null);

        return CatalogItem::query()->create([
            'catalog' => $catalog,
            'code' => $data['code'],
            'name' => $data['name'],
            'parent_code' => $definition['parent'] !== null ? $data['parent_code'] : null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => true,
        ]);
    }

    /**
     * Cambia nombre u orden. Si el elemento es del sistema, se crea la fila propia de la organización.
     *
     * @param  array{name?: string, sort_order?: int}  $changes
     */
    public function update(string $catalog, string $code, array $changes, ?int $expectedVersion = null): CatalogItem
    {
        CatalogDefinition::get($catalog);
        $item = $this->ownCopy($this->existing($catalog, $code));
        $item->fill(array_intersect_key($changes, array_flip(['name', 'sort_order'])));

        return $this->save($item, $expectedVersion, $changes);
    }

    public function setActive(string $catalog, string $code, bool $active, ?int $expectedVersion = null): CatalogItem
    {
        CatalogDefinition::get($catalog);
        $item = $this->ownCopy($this->existing($catalog, $code));
        $item->is_active = $active;

        return $this->save($item, $expectedVersion, ['is_active' => $active]);
    }

    /** Solo los propios y sin uso; lo demás se desactiva. */
    public function delete(string $catalog, string $code): void
    {
        $item = $this->existing($catalog, $code);
        $item->delete();
    }

    private function existing(string $catalog, string $code): CatalogItem
    {
        return $this->find($catalog, $code)
            ?? throw new ApiProblem(404, 'Ese elemento no existe en el catálogo.', 'catalog_item_not_found', 'Elemento no encontrado');
    }

    /** La primera edición de un elemento del sistema crea la copia propia de la organización (versión 0). */
    private function ownCopy(CatalogItem $item): CatalogItem
    {
        if (! $item->isSystem()) {
            return $item;
        }

        return new CatalogItem([
            'catalog' => $item->catalog,
            'code' => $item->code,
            'name' => $item->name,
            'parent_code' => $item->parent_code,
            'attributes_json' => $item->attributes_json,
            'is_active' => $item->is_active,
            'sort_order' => $item->sort_order,
        ]);
    }

    /**
     * @param  array<string, mixed>  $submitted
     */
    private function save(CatalogItem $item, ?int $expectedVersion, array $submitted): CatalogItem
    {
        if ($item->exists && $expectedVersion !== null) {
            $item->saveWithVersion($expectedVersion, $submitted);
        } else {
            $item->save();
        }

        return $item->refresh();
    }

    /**
     * @return array{label: string, parent: string|null, clinic_editable: bool}
     */
    private function editable(string $catalog): array
    {
        $definition = CatalogDefinition::get($catalog);
        if (! $definition['clinic_editable']) {
            throw new ApiProblem(409, 'Este catálogo es del sistema: puedes activar, desactivar o renombrar, pero no agregar elementos.', 'catalog_not_editable', 'Catálogo del sistema');
        }

        return $definition;
    }

    /**
     * @param  array{label: string, parent: string|null, clinic_editable: bool}  $definition
     */
    private function assertParent(array $definition, ?string $parentCode): void
    {
        if ($definition['parent'] === null) {
            return;
        }
        if ($parentCode === null || ! $this->isValid($definition['parent'], $parentCode)) {
            throw ValidationException::withMessages(['parent_code' => ['Elige un elemento padre válido.']]);
        }
    }
}
