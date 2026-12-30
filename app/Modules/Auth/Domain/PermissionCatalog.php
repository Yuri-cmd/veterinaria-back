<?php

namespace App\Modules\Auth\Domain;

/**
 * Catálogo de permisos (`modulo.recurso.accion`) y matriz base de roles (docs/04-roles-permisos.md).
 *
 * Un permiso "◐ con condición" de la matriz se concede aquí a nivel de rol; la condición (credencial vigente,
 * caso asignado, borrador propio) la exige cada módulo clínico en su Policy cuando se construya. Un rol operativo
 * nunca recibe atribuciones profesionales (prescribir, diagnosticar, firmar) por sí solo (§27).
 */
final class PermissionCatalog
{
    public const ALL_BRANCHES = 'admin.branches.all_access';

    /** Todo rol tiene bandeja de trabajo (tareas y alertas propias o de su rol). */
    public const INBOX = 'tasks.inbox.view';

    /** Todo rol consulta catálogos (especies, unidades, vías…): los formularios los necesitan. */
    public const CATALOG_VIEW = 'catalogs.catalog.view';

    /** Permisos exclusivos del personal de la plataforma (users.is_platform_admin); no se asignan por rol de clínica. */
    public const PLATFORM = [
        'platform.organizations.manage',
        'platform.plans.manage',
        'platform.support.break_glass',
    ];

    /** @var array<string, list<string>> permisos por grupo funcional */
    private const GROUPS = [
        'clients_view' => ['clients.client.view'],
        'clients_edit' => ['clients.client.view', 'clients.client.create', 'clients.client.update'],
        'patients_view' => ['patients.patient.view'],
        'patients_edit' => ['patients.patient.view', 'patients.patient.create', 'patients.patient.update'],
        'patients_reverse_death' => ['patients.patient.reverse_death'],
        'clients_merge' => ['clients.client.merge'],
        'patients_merge' => ['patients.patient.merge'],
        'background_view' => ['patients.background.view'],
        'background_manage' => ['patients.background.view', 'patients.background.manage'],
        'background_confirm' => ['patients.background.confirm'],
        'alerts_manage' => ['patients.alert.manage'],
        'identity_verification' => ['patients.verification.record'],
        'appointments_view' => ['scheduling.appointment.view'],
        'appointments_manage' => ['scheduling.appointment.view', 'scheduling.appointment.manage'],
        'scheduling_services' => ['scheduling.service.manage'],
        'resource_blocks' => ['scheduling.resource_block.manage'],
        'admission_view' => ['admission.admission.view'],
        'admission_manage' => ['admission.admission.view', 'admission.admission.manage'],
        'triage' => ['admission.admission.view', 'admission.admission.manage', 'admission.triage.perform'],
        'encounter_view' => ['clinical.encounter.view'],
        'encounter_edit' => ['clinical.encounter.view', 'clinical.encounter.edit'],
        'encounter_close' => ['clinical.encounter.close', 'clinical.addendum.create'],
        'diagnosis' => ['clinical.diagnosis.validate'],
        'diagnosis_catalog' => ['clinical.diagnosis.manage'],
        'clinical_forms' => ['clinical.form.manage'],
        'medication_catalog' => ['pharmacy.medication.manage'],
        'prescription' => ['pharmacy.prescription.issue', 'pharmacy.prescription.modify', 'pharmacy.prescription.void'],
        'dispensation' => ['pharmacy.dispensation.record'],
        'medication' => ['clinical.medication.administer'],
        'data_import' => ['imports.data.manage'],
        'preventive_view' => ['preventive.record.view'],
        'preventive_apply' => ['preventive.record.view', 'preventive.record.apply', 'preventive.schedule.manage'],
        'preventive_schedule' => ['preventive.record.view', 'preventive.schedule.manage'],
        'preventive_catalog' => ['preventive.protocol.manage'],
        'followup_view' => ['followup.record.view'],
        'followup_manage' => ['followup.record.view', 'followup.record.manage'],
        'lab_request' => ['lab.order.request'],
        'lab_process' => ['lab.order.process'],
        'lab_validate' => ['lab.order.validate'],
        'procedure_run' => ['clinical.procedure.create', 'clinical.procedure.execute', 'clinical.procedure.close'],
        'procedure_execute' => ['clinical.procedure.execute'],
        'surgery_schedule' => ['surgery.surgery.schedule'],
        'surgery_run' => ['surgery.surgery.schedule', 'surgery.surgery.execute', 'surgery.surgery.cancel'],
        'hospitalization_run' => ['hospitalization.stay.admit', 'hospitalization.stay.monitor', 'hospitalization.stay.discharge'],
        'hospitalization_monitor' => ['hospitalization.stay.monitor'],
        'record_export' => ['records.record.download', 'records.record.export'],
        'documents_run' => ['documents.document.create', 'documents.document.sign', 'documents.document.void'],
        'documents_draft' => ['documents.document.create'],
        'document_templates' => ['documents.template.manage'],
        'admin_core' => ['admin.users.manage', 'admin.roles.manage', 'admin.catalogs.manage', 'admin.organization.view', 'admin.organization.manage', 'admin.branches.view', 'admin.branches.manage', self::ALL_BRANCHES],
        'admin_view' => ['admin.organization.view', 'admin.branches.view'],
        'audit' => ['audit.log.view', 'privacy.request.view', 'privacy.request.manage'],
        'audit_view' => ['audit.log.view', 'privacy.request.view'],
        'restricted_notes' => ['clinical.note.view_restricted'],
        'inbox' => [self::INBOX],
        'staff_manage' => ['staff.staff.view', 'staff.staff.manage', 'staff.credential.verify'],
        'staff_view' => ['staff.staff.view'],
        'staff_schedule' => ['staff.schedule.manage'],
        'credential_verify' => ['staff.staff.view', 'staff.credential.verify'],
        'catalogs_view' => [self::CATALOG_VIEW],
    ];

    /** @var array<string, list<string>> grupos por rol base (semilla editable por organización) */
    private const ROLES = [
        'clinic_admin' => ['data_import', 'followup_view', 'preventive_view', 'document_templates', 'identity_verification', 'clients_merge', 'patients_merge', 'clients_edit', 'patients_edit', 'appointments_manage', 'scheduling_services', 'resource_blocks', 'surgery_schedule', 'documents_draft', 'admin_core', 'audit', 'staff_manage', 'staff_schedule', 'admission_view'],
        'medical_director' => ['followup_manage', 'preventive_apply', 'preventive_catalog', 'document_templates', 'dispensation', 'diagnosis_catalog', 'clinical_forms', 'medication_catalog', 'identity_verification', 'clients_merge', 'patients_merge', 'clients_edit', 'patients_edit', 'patients_reverse_death', 'appointments_manage', 'scheduling_services', 'resource_blocks', 'triage', 'encounter_view', 'encounter_edit', 'encounter_close', 'diagnosis', 'prescription', 'medication', 'lab_request', 'lab_process', 'lab_validate', 'procedure_run', 'surgery_run', 'hospitalization_run', 'record_export', 'documents_run', 'restricted_notes', 'admin_view', 'audit_view', 'admin_catalogs_clinical', 'credential_verify', 'background_manage', 'background_confirm', 'alerts_manage', 'staff_schedule'],
        'veterinarian' => ['followup_manage', 'preventive_apply', 'dispensation', 'identity_verification', 'patients_merge', 'clients_edit', 'patients_edit', 'appointments_manage', 'triage', 'encounter_view', 'encounter_edit', 'encounter_close', 'diagnosis', 'prescription', 'medication', 'lab_request', 'lab_validate', 'procedure_run', 'surgery_run', 'hospitalization_run', 'record_export', 'documents_run', 'restricted_notes', 'background_manage', 'background_confirm', 'alerts_manage'],
        'specialist' => ['followup_manage', 'preventive_apply', 'dispensation', 'identity_verification', 'patients_merge', 'clients_view', 'patients_view', 'appointments_manage', 'triage', 'encounter_view', 'encounter_edit', 'encounter_close', 'diagnosis', 'prescription', 'medication', 'lab_request', 'lab_validate', 'procedure_run', 'surgery_run', 'hospitalization_run', 'record_export', 'documents_run', 'background_manage', 'background_confirm', 'alerts_manage'],
        'nurse_assistant' => ['followup_manage', 'preventive_apply', 'dispensation', 'identity_verification', 'clients_view', 'patients_view', 'appointments_view', 'triage', 'encounter_view', 'encounter_edit', 'medication', 'lab_request', 'lab_process', 'procedure_execute', 'hospitalization_monitor', 'documents_draft', 'background_manage', 'alerts_manage'],
        'receptionist' => ['followup_manage', 'preventive_schedule', 'identity_verification', 'clients_edit', 'patients_edit', 'appointments_manage', 'surgery_schedule', 'documents_draft', 'alerts_manage', 'admission_manage'],
        'lab_technician' => ['clients_view', 'patients_view', 'encounter_view', 'lab_process', 'lab_validate'],
        'imaging_technician' => ['clients_view', 'patients_view', 'appointments_view', 'encounter_view'],
        'groomer' => ['clients_view', 'patients_view', 'appointments_manage', 'documents_draft', 'alerts_manage', 'admission_view'],
        'boarding_keeper' => ['clients_view', 'patients_view', 'appointments_manage', 'medication', 'documents_draft', 'alerts_manage', 'admission_view'],
        'customer_service' => ['followup_manage', 'preventive_schedule', 'identity_verification', 'clients_edit', 'patients_view', 'appointments_manage', 'admission_manage'],
        'auditor' => ['followup_view', 'preventive_view', 'clients_view', 'patients_view', 'appointments_view', 'encounter_view', 'record_export', 'audit_view', 'admin_view', 'all_branches', 'staff_view', 'background_view', 'admission_view'],
    ];

    /** Grupos adicionales que no caben en GROUPS por ser derivados de otro permiso. */
    private const EXTRA = [
        'admin_catalogs_clinical' => ['admin.catalogs.manage'],
        'all_branches' => [self::ALL_BRANCHES],
    ];

    /**
     * @return list<string>
     */
    public static function permissions(): array
    {
        $all = [];
        foreach ([...self::GROUPS, ...self::EXTRA] as $perms) {
            array_push($all, ...$perms);
        }

        return array_values(array_unique($all));
    }

    /**
     * @return list<string>
     */
    public static function roleNames(): array
    {
        return array_keys(self::ROLES);
    }

    /**
     * @return list<string>
     */
    public static function permissionsFor(string $role): array
    {
        $groups = [...self::GROUPS, ...self::EXTRA];
        $permissions = [];

        foreach (self::ROLES[$role] ?? [] as $group) {
            array_push($permissions, ...$groups[$group]);
        }
        if (isset(self::ROLES[$role])) {
            $permissions[] = self::INBOX;
            $permissions[] = self::CATALOG_VIEW;
        }

        // Quien ve la clínica entera (director médico, auditor, administrador) ve todas sus sedes.
        if (in_array($role, ['medical_director', 'clinic_admin', 'auditor'], true)) {
            $permissions[] = self::ALL_BRANCHES;
        }

        return array_values(array_unique($permissions));
    }
}
