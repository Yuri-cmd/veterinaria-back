<?php

namespace App\Modules\Scheduling\Application\Actions;

use App\Modules\Scheduling\Models\AppointmentService;

final class SaveAppointmentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function add(array $data): AppointmentService
    {
        $service = new AppointmentService($this->fields($data));
        $service->save();

        return $service->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AppointmentService $service, array $data, int $lockVersion): AppointmentService
    {
        $service->fill($this->fields($data));
        $service->saveWithVersion($lockVersion, $data);

        return $service->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $fields = [
            'name' => trim((string) $data['name']),
            'duration_minutes' => (int) $data['duration_minutes'],
            'buffer_minutes' => (int) ($data['buffer_minutes'] ?? 0),
            'resource_type' => ($data['resource_type'] ?? null) ?: null,
        ];
        if (array_key_exists('is_active', $data)) {
            $fields['is_active'] = (bool) $data['is_active'];
        }

        return $fields;
    }
}
