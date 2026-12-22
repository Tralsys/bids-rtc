# bids-rtc

BIDSのWebRTCシグナリングサーバーと管理画面です。PHP/SlimのAPIは `dev/backend/`、Reactの管理画面は `dev/frontend/` にあります。

## ローカル開発

初回は `dev/db/.env` と `dev/frontend/project/.env` を環境に合わせて用意します。開発用JWT署名鍵は `dev/backend/config/dev/` に置きます。

```sh
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out dev/backend/config/dev/jwt-private.pem
openssl pkey -in dev/backend/config/dev/jwt-private.pem -pubout -out dev/backend/config/dev/jwt-public.pem
export SDP_ENCRYPTION_KEY="$(openssl rand -base64 32)"
docker compose up -d --build
```

再起動でも同じ `SDP_ENCRYPTION_KEY` を使えるよう安全に保管してください。管理画面は `http://localhost`、APIは `http://localhost/api/`、Firebase Emulator UIは `http://localhost:4000` です。開発用Composeはローカルループバックで待ち受けます。

APIの認証、更新時のDB手順、テストの詳細は [バックエンドREADME](dev/backend/README.md) を参照してください。

ロリポップ！ ハイスピードプランへの本番公開は [デプロイ手順](deploy/lolipop/README.md) を参照してください。
