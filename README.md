# Certify LMS

マルチ資格対応の資格学習プラットフォームです。受講生は資格ごとの教材で学習し、演習問題・模擬試験で理解度を確かめながら、コーチの面談サポートを受けて資格取得を目指せます。

> プロジェクト構造・ドメインモデル・コードの読み進め方は [ONBOARDING.md](./ONBOARDING.md) を参照してください。

## 主な機能

| ロール | 機能 |
|---|---|
| 受講生（student） | 教材閲覧 / 演習問題・苦手分野ドリル / 模擬試験（分野別ヒートマップ・合格可能性スコア）/ 面談予約 / チャット / 学習時間・進捗・ストリーク管理 / 修了証の受領 |
| コーチ（coach） | 教材・演習問題・模試の管理 / 担当受講生の進捗フォロー / 面談対応・面談メモ / チャット |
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
| コーチ | coach@certify-lms.test | IT 系資格の担当 |
| コーチ | coach2@certify-lms.test | ビジネス系資格の担当 |
| 受講生 | student@certify-lms.test | 受講中の資格・学習履歴・面談などのデモデータ付き |
| 受講生（修了済） | graduated@certify-lms.test | プラン機能はロック。設定画面は利用可能 |

このほか、ライフサイクル（招待中 / 受講中 / 卒業 / 退会）を網羅したデモユーザーが投入されます。

> 本サービスは**招待制**です。公開の会員登録画面はありません。新規ユーザーを作るには、管理者でログイン → ユーザー管理から招待 → Mailpit で招待メールの URL を開く → オンボーディング登録、という流れになります。

## テスト

```bash
sail artisan test                  # 全テスト実行
sail artisan test --filter=Xxx    # クラス名・メソッド名で絞り込み
```

## 追加面談の購入（Stripe）の動作確認

受講生が面談パックを買う流れは「購入画面 → Stripe の外部決済画面 → 完了画面」で、**残面談回数が増えるのは Stripe からの決済完了の通知（Webhook）を受けた瞬間だけ**です（完了画面に戻っただけでは増えません）。
Stripe の**テストモード**で、実際の決済と通知受信までをローカルで試せます。

1. [Stripe ダッシュボード](https://dashboard.stripe.com/test/apikeys)（テストモード）でシークレットキー `sk_test_...` を取得し、`.env` の `STRIPE_SECRET` に設定します。
2. [Stripe CLI](https://docs.stripe.com/stripe-cli) をインストールして `stripe login` し、通知をローカルへ転送します。

   ```bash
   stripe listen --forward-to localhost:8000/webhooks/stripe
   ```

   起動時に表示される `whsec_...` を `.env` の `STRIPE_WEBHOOK_SECRET` に設定します（設定後に `sail artisan config:clear` など、アプリへ反映してください）。
3. `student@certify-lms.test` でログインし、`/meeting-quota/checkout`（ダッシュボードや面談予約画面の「追加面談を購入」）からパックを選んで決済画面へ進みます。
4. テストカード `4242 4242 4242 4242`（有効期限は未来の任意の日付、CVC は任意の 3 桁）で支払います。完了画面が表示され、`stripe listen` のターミナルに `checkout.session.completed` が流れて `[200]` が返ると、`/meeting-quota/history` の履歴と残面談回数に反映されます。
5. 決済画面の「戻る」でキャンセルすると購入選択画面に戻り、残数は変わりません。Stripe のテストカード `4000 0000 0000 0002`（カード拒否）でも残数は変わりません。

通知の挙動は次のように確認できます。

- **重複しても二重加算されない**: `stripe events resend <evt_...>` で同じ通知を再送しても、残数は 1 回分しか増えません。
- **署名検証**: `curl -X POST localhost:8000/webhooks/stripe -d '{}'`（署名なし）は 400 になり、何も変わりません。
- **想定外の通知**: `stripe trigger payment_intent.succeeded` のような対象外の通知は `[200]` で受け流します（ログに記録のみ）。

`migrate:fresh --seed` では、決済状態の異なる購入記録（完了 / 保留 / 失敗）が `student@certify-lms.test` と `student-noquota@certify-lms.test` などに投入されます。完了分だけが面談回数履歴・残数に反映され、保留・失敗は反映されません。

> 返金は管理者が Stripe ダッシュボードから手動で行います（本アプリの残数は自動では戻りません）。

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
- `AI_CHAT_*` / `GEMINI_*` — AI 相談（Gemini AI チャットボット）の設定です。
  - `AI_CHAT_ENABLED=false` で機能全体（画面・ルート・右下のウィジェット・サイドバーの導線）を無効化できます
  - `AI_CHAT_DRIVER=fake`（既定）は実 API に接続せず固定応答を返します。API キーなしで送受信を確認できます。質問文に `[fake-429]` / `[fake-503]` / `[fake-error]` を含めると、それぞれ Gemini の制限・停止・通信失敗のエラー応答を再現できます
  - 実際の Gemini に接続するときは `AI_CHAT_DRIVER=gemini` にして `GEMINI_API_KEY`（[Google AI Studio](https://aistudio.google.com/) で発行）を設定します。driver が `gemini` でキーが未設定の環境では、送信せずに「利用できない」旨を案内します
  - `AI_CHAT_DAILY_LIMIT`（受講生 1 人あたりの 1 日の送信回数。超過すると 429）/ `AI_CHAT_HISTORY_LIMIT`（AI に引き継ぐ直近のやり取りの件数）/ `AI_CHAT_TITLE_GENERATION`（会話タイトルの AI 自動付与。false なら質問文の冒頭をタイトルにする）
  - AI の応答時間・トークン数・失敗理由は `storage/logs/ai-chat-*.log` に記録されます（API キーや質問・回答の本文は出力しません）
- `STRIPE_SECRET` / `STRIPE_WEBHOOK_SECRET` — 追加面談の購入（Stripe Checkout）の設定です。手順は下の「追加面談の購入（Stripe）の動作確認」を参照してください
  - `STRIPE_SECRET` が未設定の環境では、購入画面で「決済サービスが設定されていません」と案内し、Stripe へは接続しません
  - `STRIPE_WEBHOOK_SECRET` が未設定の環境では、`POST /webhooks/stripe` の通知を署名検証できないため**すべて 400 で拒否**します（検証を素通りさせません）

- `SANCTUM_STATEFUL_DOMAINS` / `SESSION_DOMAIN` / `CORS_ALLOWED_ORIGINS` — 通知ポップオーバーの JSON API（`/api/v1/notifications`）は Sanctum の SPA Cookie 認証で保護しています。同一オリジン（既定の `http://localhost:8000`）では設定不要です。BE と FE を別オリジンに分ける場合のみ、FE のホストを `SANCTUM_STATEFUL_DOMAINS` に、FE のオリジンを `CORS_ALLOWED_ORIGINS` に追加し、`SESSION_DOMAIN` を共通の親ドメインにしてください

新しい環境変数やセットアップ手順を追加した場合は、`.env.example` と本 README に追記し、チームの誰でも環境を再現できる状態を保ってください。
