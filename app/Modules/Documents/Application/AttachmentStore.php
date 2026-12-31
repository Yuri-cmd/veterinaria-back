<?php

namespace App\Modules\Documents\Application;

use App\Core\Files\ScanResult;
use App\Core\Http\ApiProblem;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Documents\Jobs\ScanAttachment;
use App\Modules\Documents\Models\Attachment;
use App\Modules\FollowUps\Models\FollowUp;
use App\Modules\Patients\Models\Patient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Guarda un archivo del paciente (R10, C21): el tipo se decide por el contenido y no por el nombre, las fotos se
 * reescriben sin metadatos (EXIF/GPS), y nada se descarga hasta que el antivirus lo dé por limpio.
 */
final class AttachmentStore
{
    /**
     * @param  array{patient_id: string, encounter_id?: string|null, follow_up_id?: string|null, category: string, note?: string|null}  $data
     */
    public function store(UploadedFile $file, array $data): Attachment
    {
        $patient = Patient::query()->findOrFail($data['patient_id']);
        $encounter = null;
        if (! empty($data['encounter_id'])) {
            $encounter = Encounter::query()->where('patient_id', $patient->id)->findOrFail($data['encounter_id']);
        }

        $followUp = null;
        if (! empty($data['follow_up_id'])) {
            $followUp = FollowUp::query()->where('patient_id', $patient->id)->findOrFail($data['follow_up_id']);
        }

        $mime = (string) $file->getMimeType();
        /** @var array<string, array{0: string, 1: int}> $types */
        $types = config('files.types');
        if (! isset($types[$mime])) {
            $this->reject('Ese tipo de archivo no se admite. Usa una foto (JPG, PNG o WebP), un PDF o un DICOM.');
        }
        [$extension, $maxKilobytes] = $types[$mime];
        if ($file->getSize() > $maxKilobytes * 1024) {
            $this->reject('El archivo pesa más de '.intdiv($maxKilobytes, 1024).' MB.');
        }

        $content = str_starts_with($mime, 'image/') ? $this->withoutMetadata($file, $mime) : (string) $file->get();
        $path = 'attachments/'.$patient->organization_id.'/'.Str::ulid().'.'.$extension;
        Storage::disk('local')->put($path, $content);

        $attachment = Attachment::query()->create([
            'patient_id' => $patient->id, 'encounter_id' => $encounter?->id, 'follow_up_id' => $followUp?->id, 'category' => $data['category'],
            'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 160),
            'mime' => $mime, 'size' => strlen($content), 'sha256' => hash('sha256', $content), 'path' => $path,
            'scan_status' => ScanResult::Pending, 'note' => $data['note'] ?? null, 'uploaded_by' => Auth::id(),
        ]);

        ScanAttachment::dispatch($attachment->organization_id, $attachment->id)->onConnection((string) config('files.scan_connection'));
        $attachment->refresh();
        if ($attachment->scan_status === ScanResult::Infected) {
            throw new ApiProblem(422, 'El antivirus rechazó el archivo. No se guardó.', 'file_infected');
        }

        return $attachment;
    }

    /** Vuelve a dibujar la imagen: se pierden los metadatos y cualquier contenido escondido. */
    private function withoutMetadata(UploadedFile $file, string $mime): string
    {
        $size = @getimagesize((string) $file->getRealPath());
        if ($size === false || (int) config('files.max_image_pixels') < $size[0] * $size[1]) {
            $this->reject('La imagen está dañada o es demasiado grande.');
        }
        $image = @imagecreatefromstring((string) $file->get());
        if ($image === false) {
            $this->reject('La imagen está dañada.');
        }

        // La cámara guarda el giro en los metadatos que se van a quitar: se aplica antes.
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $angle = match (@exif_read_data((string) $file->getRealPath())['Orientation'] ?? 1) {
                3 => 180, 6 => -90, 8 => 90, default => 0,
            };
            $image = $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
        }

        imagesavealpha($image, true);
        ob_start();
        match ($mime) {
            'image/png' => imagepng($image),
            'image/webp' => imagewebp($image, null, 90),
            default => imagejpeg($image, null, 90),
        };

        return (string) ob_get_clean();
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => [$message]]);
    }
}
