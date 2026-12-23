<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | PDF 出力用の日本語フォント
    |--------------------------------------------------------------------------
    |
    | mpdf 同梱フォントには日本語グリフが無いため、Sail イメージに導入済みの IPAGothic を使う。
    | `font_file` が存在しない環境では PDF を生成できない（CertificatePdfGenerationException）。
    |
    */

    'font_file' => '/usr/share/fonts/opentype/ipafont-gothic/ipag.ttf',

    // mpdf の一時ファイル置き場（書き込み可能であること）
    'temp_dir' => storage_path('framework/cache/mpdf'),

];
