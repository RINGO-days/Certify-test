# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## プロジェクト概要

Certify LMS は、マルチ資格対応の資格学習プラットフォームです。Laravel 10 / Blade / Tailwind / Vite（素の JavaScript、フレームワークなし）で構成され、開発環境は Laravel Sail（Docker）です。ロールは受講生（student）・コーチ（coach）・管理者（admin）の 3 種類で、サービスは**招待制**です（公開の会員登録はありません）。

詳細は `README.md`（環境構築・ログインアカウント）と `ONBOARDING.md`（レイヤー構成・ドメインモデル・手本となる既存コードの対応表）を参照してください。ここには、複数ファイルを読まないと分からない要点だけをまとめます。

## よく使うコマンド

コマンドは Sail 経由で実行します（`alias sail='./vendor/bin/sail'` 前提）。

```bash
sail up -d                          # コンテナ起動（アプリ :8000 / phpMyAdmin :8080 / Mailpit :8025）
sail artisan migrate:fresh --seed   # DB を初期状態に戻す（いつでも再実行してよい）
sail npm run dev                    # Vite 開発サーバ（Blade / JS / CSS 編集時）
sail npm run build                  # フロントエンドのビルド

sail artisan test                          # 全テスト
sail artisan test --filter=クラス名やメソッド名   # 単一テスト・絞り込み
sail artisan test tests/Feature/Http/Meeting/StoreTest.php   # ファイル指定

sail bin pint --dirty               # 変更ファイルのみ整形（コミット前に実行）
sail bin pint --test                # 整形漏れの確認（CI 相当）
```

- `composer.json` に `test:coverage` / `test:coverage-min`（カバレッジ 80% 以上を要求）のスクリプトがあります。
- テストは `phpunit.xml` で `DB_DATABASE=testing`、`QUEUE_CONNECTION=sync`、`MAIL_MAILER=array` に固定されます。
- Pint は `declare(strict_types=1)` を強制します（`pint.json`）。新規 PHP ファイルは冒頭に `declare(strict_types=1);` を書いてください。

## ログインアカウント

`migrate:fresh --seed` 後に使える固定アカウントです（パスワードはすべて `password`）。詳細は `README.md` を参照してください。

| ロール | メールアドレス | 備考 |
|---|---|---|
| 管理者 | `admin@certify-lms.test` | 全機能にアクセス可能 |
| コーチ | `coach@certify-lms.test` | IT 系資格の担当 |
| コーチ | `coach2@certify-lms.test` | ビジネス系資格の担当 |
| 受講生 | `student@certify-lms.test` | 受講中の資格・学習履歴・面談などのデモデータ付き |
| 受講生（修了済） | `graduated@certify-lms.test` | プラン機能はロック。設定画面は利用可能 |

## アーキテクチャ

リクエストは次の順に流れ、**各層の責務を守ること**がこのプロジェクトの流儀です。

```
routes/web.php → Middleware → Controller → FormRequest → Action(UseCases) → Service / Model → view() / redirect()
```

- **Controller は薄く保つ**。「FormRequest 受取 → Action 呼び出し → レスポンス」の 3 手のみで、ビジネスロジックは持ちません。
- **Action（`app/UseCases/{Entity}/{動詞}Action.php`）は 1 業務操作 = 1 クラス**です（例: `StoreAction` / `PublishAction` / `SubmitAction`）。`app/Services/` は複数 Entity にまたがる集計・判定ロジック専用で、Action とは使い分けます。
- **FormRequest（`app/Http/Requests/{Entity}/`）が `rules()` と `authorize()` の両方を担います**。認可の実体は `app/Policies/`（`AuthServiceProvider` で登録）です。
- `app/Exceptions/` はドメインごとのサブディレクトリに分かれたドメイン例外です。
- 新しい実装を書くときは、`ONBOARDING.md` §4 の「手本表」から最も近い既存実装を選び、構造・命名・テストの形を倣います（例: マスタ CRUD は `QuestionCategory` 一式）。

### ルーティングとミドルウェア

`routes/web.php` は「ロール × ミドルウェア」のグループ単位で構成されています。

- `role:student` / `role:admin,coach` などの `role:` エイリアスは `EnsureUserRole` です。
- `active-learning`（`EnsureActiveLearning`）は、**学習中ステータスの受講生のみ**を通します。修了者・退会者によるアクセスを防ぐ用途です。
- `resolve-default-enrollment:{route名}` は、デフォルト資格が決まっていれば canonical URL（`enrollments/{enrollment}/...`）へリダイレクトします。
- 資格をまたいで使う受講生向け機能は `enrollments/{enrollment}/...` の URL に Enrollment を含めます。
- `routes/api.php` は Sanctum 認証の最小構成のみです。

### ドメインの中心

**`Enrollment`（受講生 × 資格の受講登録）が中心エンティティ**です。学習ステータス、目標受験日、学習ターム（`basic_learning` → `mock_practice`）を持ちます。教材は `Certification > Part > Chapter > Section` の 3 階層で、演習問題（`SectionQuestion`）は Section に紐づきます。

注意点:
- 状態は `app/Enums/` の PHP Enum（`EnrollmentStatus` / `MeetingStatus` / `UserRole` など）で表現します。状態遷移にはログテーブル（`*_status_logs`、`user_plan_logs`）が対応します。

### 定期バッチ

`app/Console/Kernel.php` に登録された日次・15 分間隔のバッチ（受講の期限切れ失敗化、招待の期限切れ処理、プラン満了による卒業、滞留した学習セッションのクローズ、面談の自動完了）があります。時刻は互いのロック競合を避けるためにずらしてあります。新しいバッチを足すときは既存の時刻と被らないようにしてください。

### フロントエンド

Blade / CSS / JS は**完成形で提供されている**ため、主な作業はバックエンドです。

- 各 Blade / JS ファイルの先頭ヘッダコメントに、その画面の役割と構成（JS なら読む `data-*` 属性）が書かれています。**まずそのヘッダを読んでください。**
- Blade と JS の接点は `data-*` 属性です。
- 共通 UI は `<x-...>` コンポーネント（`resources/views/components/`）を使い、同じ UI を作り直さないでください。`APP_ENV=local` では `/_dev/components` で一覧を確認できます。
- サイドバー・TopBar などの常駐部品のデータは `app/View/Composers/` の View Composer が供給します。各 Controller から渡す必要はありません。

### テストの置き場所

- `tests/Feature/Http/{Entity}/` — HTTP 経由（`actingAs()` でロール別に検証）
- `tests/Feature/UseCases/{Entity}/` — Action 単位
- `tests/Unit/` — Model / Service / Policy

## 規約

### Architecture テストで強制されているもの（`tests/Feature/Architecture/`）
- `app/Http/Controllers/`・`app/UseCases/{Entity}/`・`tests/Feature/Http/` に、`Admin/`・`Coach/`・`Student/` のロール別ディレクトリを作らない。ロールの違いは Policy で分岐させ、管理者用ルート（例: `admin.*`）も同じ Controller に向ける（手本: `ChatRoomController`）。
- `app/UseCases/` 配下のクラス名は `Action` で終わらせる。
- `Dashboard*` という名前の Service / Policy / Middleware は新設しない。Dashboard の Action では `Cache::` を使わず、Dashboard の Blade では `DB::` や `Model::query` を呼ばない。
- 新しい構造規約を足すときは、同じ場所にテストを追加して強制する。

### 提供済みフロントエンドとの契約
- `resources/views/{feature}/` の Blade が正。実装前に読み、ルート名・Enum のクラス名とケース名・Policy の能力名・モデルの属性、リレーション、`withCount` 名を grep で洗い出し、バックエンドを合わせる。Blade 側を直さない。

### DB・モデル
- 新規テーブルの主キーは既存に合わせて ULID（`ulid('id')->primary()` / `foreignUlid`、モデルに `HasUlids`）にする。
- 一覧は `with()` / `withCount()` で関連を取得し、N+1 を起こさない。クエリ数がスレッド件数に比例しないことをテストで確認する（手本: `tests/Feature/Http/QaThread/IndexTest.php`）。

### 既知の注意点
- `EnsureActiveLearning`（`active-learning`）は、現状 `in_progress` 以外のユーザーを弾きません。既存の `tests/Feature/Middleware/EnsureActiveLearningTest.php` などが失敗する状態で、修正は別チケットの範囲です。新機能のテストでは「ミドルウェアが適用されていること」までを確認し、修了者の拒否はこのミドルウェアに頼らないでください。
- `main` の時点で約 65 件のテストが失敗しています。新規の失敗かどうかは、`main` との比較で判断してください。

## 開発の進め方

- ブランチ名はチケット ID（例: `feature/S-B-01`）。PR は `.github/PULL_REQUEST_TEMPLATE.md` の見出し（概要 / 調査・設計判断 / 実装内容 / 自動テスト / 動作確認）に沿って書きます。
- 新しいテーブルを追加する場合は、`database/seeders/` にも動作確認用のデータを追加します。`DatabaseSeeder` の `call` 順が依存順です（ユーザー → プラン → 資格 → 受講登録 → 教材 → 学習・模試・面談・チャット）。
- 新しい環境変数やセットアップ手順を追加した場合は、`.env.example` と `README.md` にも追記します。
- チャットのリアルタイム配信（Pusher）は、`BROADCAST_DRIVER=log`（既定）でもメッセージの送受信自体は動作します。ローカル開発で Pusher のキーは不要です。
