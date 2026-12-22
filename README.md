# Certify LMS

マルチ資格対応の資格学習プラットフォームです。受講生は資格ごとの教材で学習し、演習問題・模擬試験で理解度を確かめながら、コーチの面談サポートを受けて資格取得を目指せます。

> プロジェクト構造・ドメインモデル・コードの読み進め方は [ONBOARDING.md](./ONBOARDING.md) を参照してください。

## 主な機能

| ロール | 機能 |
|---|---|
| 受講生（student） | 教材閲覧 / 演習問題・苦手分野ドリル / 模擬試験（分野別ヒートマップ・合格可能性スコア）/ 面談予約 / チャット / 学習時間・進捗・ストリーク管理 / 修了証の受領 |
| コーチ（coach） | 教材・演習問題・模試の管理 / 担当受講生の進捗フォロー / 面談対応・面談メモ / Google カレンダー連携（任意）/ チャット |
| 管理者（admin） | ユーザー招待・管理 / 資格・資格分類マスタ管理 / 資格へのコーチ割当 / 面談回数の付与 / 全体ダッシュボード |

## 動作環境

- Docker Desktop / Docker Compose
- 開発環境は Laravel Sail で構築します（PHP コンテナ・MySQL・Mailpit・phpMyAdmin を起動）

## 環境構築手順

### 1. リポジトリの clone

```bash
git clone <このリポジトリの URL>
cd <リポジトリ名>
```

### 2. 環境変数ファイルの作成

```bash
cp .env.example .env
```

`.env.example` は Sail 向けに設定済みのため、コピーするだけでローカル開発を始められます（外部サービス連携のキーは後述）。

### 3. 依存パッケージのインストール（初回のみ）

`vendor/` がまだ無いため、初回のみ Docker 経由で Composer を実行します。

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs
```

### 4. Sail エイリアスの設定（推奨）

```bash
alias sail='./vendor/bin/sail'
```

以降のコマンドはこのエイリアス前提で記載します（未設定の場合は `./vendor/bin/sail` に読み替えてください）。

### 5. コンテナの起動

```bash
sail up -d
```

### 6. アプリケーションの初期化

```bash
sail artisan key:generate
sail artisan storage:link
sail artisan migrate:fresh --seed
```

`storage:link` は教材画像・プロフィール画像の配信に必要です。`migrate:fresh --seed` でテーブル作成とデモデータ投入が行われます（いつでも再実行してデータを初期状態に戻せます）。

### 7. フロントエンドのビルド

```bash
sail npm install
sail npm run build
```

Blade / CSS / JS を編集しながら開発する場合は、`build` の代わりに `sail npm run dev` を起動したままにしてください（Vite のホットリロードが効きます）。

### 8. 動作確認

http://localhost:8000 にアクセスし、下記の[ログインアカウント](#ログインアカウント)でログインできればセットアップ完了です。

## 開発環境 URL

| 用途 | URL |
|---|---|
| アプリケーション | http://localhost:8000 |
| phpMyAdmin（DB 確認） | http://localhost:8080 |
| Mailpit（メール確認） | http://localhost:8025 |

アプリケーションが送信するメール（招待メールなど）はすべて Mailpit に届きます。実際のメールは送信されません。

## ログインアカウント

`migrate:fresh --seed` 後、以下の固定アカウントが使えます（パスワードはすべて `password`）。

| ロール | メールアドレス | 備考 |
|---|---|---|
| 管理者 | admin@certify-lms.test | 全機能にアクセス可能 |
| コーチ | coach@certify-lms.test | IT 系資格の担当。Google カレンダー連携済（ダミー） |
| コーチ | coach2@certify-lms.test | ビジネス系資格の担当。Google カレンダー未連携 |
| 受講生 | student@certify-lms.test | 受講中の資格・学習履歴・面談などのデモデータ付き |
| 受講生（修了済） | graduated@certify-lms.test | プラン機能はロック。設定画面は利用可能 |

このほか、ライフサイクル（招待中 / 受講中 / 卒業 / 退会）を網羅したデモユーザーが投入されます。

> 本サービスは**招待制**です。公開の会員登録画面はありません。新規ユーザーを作るには、管理者でログイン → ユーザー管理から招待 → Mailpit で招待メールの URL を開く → オンボーディング登録、という流れになります。

## テスト

```bash
sail artisan test                  # 全テスト実行
sail artisan test --filter=Xxx    # クラス名・メソッド名で絞り込み
```

## コード整形

Laravel Pint を使用しています。コミット前に実行してください。

```bash
sail bin pint --dirty    # 変更ファイルのみ整形
sail bin pint --test     # 整形漏れの確認（CI 相当のチェック）
```

## 使用技術

- PHP 8.5 / Laravel 10
- MySQL 8.4
- Laravel Fortify（認証）/ Laravel Sanctum（API 認証）
- Blade + Tailwind CSS + Vite（JavaScript は素の JS、フレームワーク不使用）
- PHPUnit / Laravel Pint
- league/commonmark（教材本文の Markdown レンダリング）
- Pusher（チャットのリアルタイム配信）
- Docker（Laravel Sail）

## 環境変数

`.env.example` をコピーするだけで、すべての機能がローカルで動作します（メールは Mailpit に配信されます）。

- `PUSHER_*` — チャットのリアルタイム配信に使用します。有効にする場合は Pusher のキーを取得して設定し、`BROADCAST_DRIVER=pusher` に変更してください。未設定（既定の `BROADCAST_DRIVER=log`）でもメッセージの送受信自体は動作し、相手画面へのリアルタイム反映のみ行われません

### Google カレンダー連携（コーチの面談予約）

コーチは設定画面の「面談設定」タブから自分の Google アカウントを連携できます（任意）。連携すると、Google カレンダーに予定がある時刻は受講生の予約画面の空き枠から外れ、面談の成立・キャンセルがコーチの Google カレンダーへ自動で登録・削除されます。Google との通信に失敗しても、空き枠表示・予約・キャンセルは止まらず、従来の空き判定で動きます。

- `GOOGLE_CALENDAR_DRIVER` — `fake`（`.env.example` の既定）または `google`
  - `fake`: 実 Google には接続しません。連携ボタンを押すと認可画面を経由せずに連携が完了し、**毎日 20:00〜21:00 が埋まっている**カレンダーとして動作します。`migrate:fresh --seed` で `coach@certify-lms.test` は連携済（ダミートークン）、`coach2@certify-lms.test` は未連携になるため、`coach@` では 20:00 の枠が予約画面に出ないこと、連携解除、`coach2@` での連携を確認できます
  - `google`: 実際の Google に接続します。Google Cloud で OAuth クライアント（ウェブアプリ）を作成し、承認済みのリダイレクト URI に `GOOGLE_REDIRECT_URI` と同じ値（既定は `${APP_URL}/settings/google-calendar/callback`）を登録して、`GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` を設定してください。要求するスコープは `calendar.events` と `calendar.calendarlist.readonly` です
- 空き判定: 60 分スロットに 1 分でも重なる予定を「埋まっている」とみなします。終日予定・「空き時間」として登録された予定・辞退済みの予定・キャンセル済みの予定は無視します
- 連携を解除しても、解除前に Google へ登録済みの予定は削除されません。連携前に成立した予約を遡って Google へ登録することもありません
- Google 側でアクセスが取り消された（リフレッシュトークンが失効した）場合は、連携情報を削除して「未連携」に戻します。一時的な通信失敗では連携情報を残し、次回の呼び出しで再試行します

> **本番運用での注意**: OAuth のアクセストークン / リフレッシュトークンは `google_credentials` テーブルに**平文で保存**しています（暗号化は本機能のスコープ外）。本番運用では、モデルの `encrypted` キャスト（Laravel の暗号化）などで保存時に暗号化することを推奨します。

新しい環境変数やセットアップ手順を追加した場合は、`.env.example` と本 README に追記し、チームの誰でも環境を再現できる状態を保ってください。
