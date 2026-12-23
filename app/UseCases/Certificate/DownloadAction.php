<?php

declare(strict_types=1);

namespace App\UseCases\Certificate;

use App\Exceptions\Certification\CertificatePdfNotFoundException;
use App\Models\Certificate;
use App\Services\CertificatePdfService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 修了証 PDF をファイル添付形式（Content-Disposition: attachment）で返すユースケース。
 * 認可は Controller 側（DownloadRequest → CertificatePolicy::download）で判定済みの前提。
 */
final class DownloadAction
{
    /**
     * @throws CertificatePdfNotFoundException 保管領域に PDF が無い
     */
    public function __invoke(Certificate $certificate): StreamedResponse
    {
        $disk = Storage::disk(CertificatePdfService::DISK);

        if (! $disk->exists($certificate->pdf_path)) {
            throw new CertificatePdfNotFoundException;
        }

        $certificate->loadMissing('certification');
        $name = preg_replace('/[\/\\\\:*?"<>|\x00-\x1F]/u', '_', (string) $certificate->certification?->name);

        return $disk->download(
            $certificate->pdf_path,
            "修了証_{$name}.pdf",
            ['Content-Type' => 'application/pdf'],
        );
    }
}
