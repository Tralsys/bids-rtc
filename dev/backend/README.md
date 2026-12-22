# BIDS WebRTC Signaling API

PHP 8.3 / Slim 4 / MySQL。OpenAPIの定義元はコントローラーとモデルのPHP属性です。定義を変更したら、このディレクトリで `composer generate-openapi` を実行します。生成先は [docs/openapi.yaml](docs/openapi.yaml) です。

## 認証

- `/apps`、`/clients`、`/admin/logs` はFirebase IDトークンを `Authorization: Bearer …` で送ります。ログ閲覧にはFirebaseの管理者クレームも必要です。
- SDP交換には登録済みWebRTCクライアントのアクセストークンと、登録時に発行された `X-Client-Id` を送ります。既存のBearerクライアントはそのまま利用できます。クライアントを削除すると、そのクライアントのアクセストークンも以降のリクエストで拒否されます。
- DPoPを有効にしたクライアントでは、リフレッシュトークンとアクセストークンの両方を登録時の鍵に紐づけます。既存のBearerクライアントを移行する場合は、DPoPクライアントを新規登録してから古いクライアントを削除してください。

### DPoPの利用手順

1. クライアントで2048〜4096ビットのRSA鍵ペア（公開指数65537）を生成し、秘密鍵を安全に保管します。`POST /clients` にはFirebaseのBearerと、クライアントの鍵で署名した `DPoP` ヘッダーを送ります。
2. `PUT /client_token` ではリフレッシュトークンを `application/jose` の本文に入れ、新しい `DPoP` ヘッダーを送ります。レスポンスはアクセストークンJWTです。`POST /client_token/rotate` にも同じ形式で送信でき、レスポンスの `refresh_token` と `access_token` を保存します。
3. SDP交換では `Authorization: DPoP <access-token>`、`DPoP: <proof-jwt>`、`X-Client-Id` を送ります。

Proof JWTのヘッダーは `typ: dpop+jwt`、`alg: RS256`、公開JWK（`kty`、`n`、`e`）です。ペイロードには毎回新しい `jti`、Unix秒の `iat`、HTTPメソッド `htm`、クエリとフラグメントを除いた公開HTTPS URL `htu` を入れます。SDP交換時はさらに、送信するアクセストークンのSHA-256をパディングなしbase64urlにした `ath` を入れます。再試行時も新しいproofを生成してください。サーバーは直近60秒のproofを受け付け、共有MySQLの一意制約で同じ鍵と `jti` の再利用を拒否します。OAuth認可サーバーやnonce交渉は提供しません。[RFC 9449](https://www.rfc-editor.org/rfc/rfc9449.html)

## デプロイと既存環境の更新

- 既存DBには [1_dpop_replays.sql](../db/init_sql/1_dpop_replays.sql) を適用します。新規のDocker DBには起動時に適用されます。APIの複数レプリカは同じMySQLを使い、時刻を同期してください。
- `DPOP_PUBLIC_BASE_URL` にクライアントがアクセスするHTTPSのベースURLを設定します。例は `https://rtc.example.com/api` です。この例ではリバースプロキシが `/api` を除いてバックエンドへ転送します。バックエンドはTLSを終端する信頼済みプロキシ経由で公開し、内部のHTTPポートは外部に公開しません。
- `SDP_ENCRYPTION_KEY` に `openssl rand -base64 32` で生成した本番専用の秘密鍵を設定し、全レプリカで同一にします。新しいSDPレコードはAES-256-GCMで認証付き暗号化します。更新前のSDPレコードは読めないため、進行中のシグナリングを終えてから切り替えてください。更新後に新規接続を開始できます。
- 本番では `APP_ENV=prod` を設定し、本番専用のJWT鍵、DB接続設定（`DB_DSN`、`DB_USERNAME`、`DB_PASSWORD` または本番設定ファイル）、Firebaseのプロジェクトとサービスアカウントを実行時に渡します。テスト用鍵は本番イメージのビルド対象から除外しています。Firebase Emulatorを指定した場合、本番APIは起動時のリクエストを拒否します。
- ブラウザーとAPIを別オリジンにする場合は、`CORS_ALLOWED_ORIGINS` に許可するオリジンをカンマ区切りで指定します。

## テスト

リポジトリのルートから実行します。

```sh
docker compose -f docker-compose.test.yml --profile unit run --rm unit-test
docker compose -f docker-compose.test.yml --profile integration run --rm integration-test
docker compose -f docker-compose.test.yml --profile e2e run --rm e2e-runner
```

E2EはFirebase EmulatorとMySQLを使い、既存Bearerフロー、DPoPの鍵紐づけ、proofの同時再利用拒否、トークン更新、SDP交換を確認します。
