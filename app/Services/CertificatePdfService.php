<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\Certification\CertificatePdfGenerationException;
use App\Models\Certificate;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Throwable;

/**
 * 修了証 PDF の生成と保管（`private` ディスク）を担うサービス。
 *
 * Blade `certificates/pdf.blade.php`（全資格共通テンプレ）を mpdf で PDF 化し、`$certificate->pdf_path` に保存する。
 * 失敗はすべて CertificatePdfGenerationException に変換する。呼び出し側（Certificate\IssueAction）が
 * 発行トランザクションごとロールバックして「修了証は未発行」の状態に保つ。
 */
class CertificatePdfService
{
    public const DISK = 'private';

    /**
     * PDF を生成して `pdf_path` に保存する。
     *
     * @throws CertificatePdfGenerationException
     */
    public function generateAndStore(Certificate $certificate): void
    {
        try {
            $binary = $this->render($certificate);

            if (! Storage::disk(self::DISK)->put($certificate->pdf_path, $binary)) {
                throw new \RuntimeException('修了証 PDF を保管領域に書き込めませんでした。');
            }
        } catch (CertificatePdfGenerationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw new CertificatePdfGenerationException($e);
        }
    }

    /**
     * 保存済みの PDF を削除する（発行失敗時の孤児ファイル掃除用）。
     */
    public function delete(string $path): void
    {
        Storage::disk(self::DISK)->delete($path);
    }

    private function render(Certificate $certificate): string
    {
        $fontFile = (string) config('pdf.font_file');
        if (! is_file($fontFile)) {
            throw new \RuntimeException("日本語フォントが見つかりません: {$fontFile}");
        }

        $tempDir = (string) config('pdf.temp_dir');
        if (! is_dir($tempDir) && ! mkdir($tempDir, 0775, true) && ! is_dir($tempDir)) {
            throw new \RuntimeException("mpdf の一時ディレクトリを作成できません: {$tempDir}");
        }

        $certificate->loadMissing(['user', 'certification']);

        $html = view('certificates.pdf', ['certificate' => $certificate])->render();

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'tempDir' => $tempDir,
            'fontDir' => [dirname($fontFile)],
            'fontdata' => [
                'ipagothic' => ['R' => basename($fontFile), 'B' => basename($fontFile)],
            ],
            'default_font' => 'ipagothic',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 15,
            'margin_bottom' => 15,
        ]);
        $mpdf->SetTitle('修了証');
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }
}
