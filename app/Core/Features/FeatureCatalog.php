<?php

namespace App\Core\Features;

/**
 * Módulos contratables y ediciones comerciales (§38, R5). El núcleo (agenda básica, clientes, pacientes, historia,
 * bandeja, catálogos, personal, auditoría) va en todas las ediciones y no se bloquea.
 *
 * Las ediciones son una propuesta inicial: el área comercial define la composición final y los límites.
 */
final class FeatureCatalog
{
    /** Edición con la que nace una clínica si el alta no indica otra. */
    public const DEFAULT_PLAN = 'complete';

    /** @var array<string, string> clave => nombre visible */
    public const FEATURES = [
        'laboratory' => 'Laboratorio',
        'imaging' => 'Imágenes',
        'surgery' => 'Cirugía',
        'hospitalization' => 'Hospitalización',
        'pharmacy' => 'Farmacia e inventario',
        'billing' => 'Caja y facturación',
        'grooming' => 'Peluquería',
        'boarding' => 'Hospedaje',
        'client_portal' => 'Portal del tutor',
        'notifications' => 'Recordatorios y notificaciones',
        'reports' => 'Reportes',
        'ai_assistant' => 'Asistente con IA',
    ];

    /**
     * @var array<string, array{label: string, features: list<string>, limits: array{max_branches: int|null, max_users: int|null, storage_quota_mb: int|null}}>
     */
    public const PLANS = [
        'essential' => [
            'label' => 'Esencial',
            'features' => ['notifications', 'billing'],
            'limits' => ['max_branches' => 1, 'max_users' => 5, 'storage_quota_mb' => 5120],
        ],
        'professional' => [
            'label' => 'Profesional',
            'features' => ['laboratory', 'imaging', 'surgery', 'hospitalization', 'pharmacy', 'billing', 'notifications', 'reports', 'client_portal'],
            'limits' => ['max_branches' => 3, 'max_users' => 25, 'storage_quota_mb' => 51200],
        ],
        'complete' => [
            'label' => 'Integral',
            'features' => ['laboratory', 'imaging', 'surgery', 'hospitalization', 'pharmacy', 'billing', 'grooming', 'boarding', 'client_portal', 'notifications', 'reports', 'ai_assistant'],
            'limits' => ['max_branches' => null, 'max_users' => null, 'storage_quota_mb' => null],
        ],
    ];

    public static function exists(string $feature): bool
    {
        return isset(self::FEATURES[$feature]);
    }
}
