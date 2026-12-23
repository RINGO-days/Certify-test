<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Certificate\DownloadRequest;
use App\Models\Certificate;
use App\UseCases\Certificate\DownloadAction;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 修了証 PDF のダウンロード Controller（3 ロール共有）。
 *
 * 認可は DownloadRequest::authorize → CertificatePolicy::download（本人 / 担当コーチ / 管理者）で完結する。
 * 修了証は永続資産のため `active-learning` は付けない（修了者・卒業者も本人の修了証を DL できる）。
 */
class CertificateController extends Controller
{
    public function download(DownloadRequest $request, Certificate $certificate, DownloadAction $action): StreamedResponse
    {
        return $action($certificate);
    }
}
