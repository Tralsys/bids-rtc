# ロリポップ！ ハイスピードプランでの Blue–Green デプロイ

本番とステージングのHTTPSドメインを、どちらも同じ公開フォルダ `bids-rtc`（SSH上の `~/web/bids-rtc`）に割り当てます。ここに置くのは [index.php](index.php) と [.htaccess](.htaccess) だけです。初回に手動で配置し、アプリの各リリースと切り替え先の状態は `~/bids-rtc` に保存します。ドメインや公開フォルダの設定を変えずに、状態ファイルを1回のリネームで更新して切り替えます。[ロリポップのマルチドメイン設定](https://lolipop.jp/manual/user/multi-domain/)、[Webサーバーの仕様](https://lolipop.jp/manual/hp/web-server/)

## 初回設定

1. 2つのドメインでHTTPSとPHP 8.3以降を有効にします。SSHを有効にしてデプロイ専用鍵を用意し、`ssh.lolipop.jp:2222` の確認済みホスト鍵を用意します。[ロリポップのサーバー仕様](https://lolipop.jp/service/server-spec/)
   `~/bids-rtc/bin/` に `server-entry.sh` と `activate.sh` を置きます。デプロイ鍵の公開鍵は `~/.ssh/authorized_keys` に `restrict,command="/bin/bash <SSHホームの絶対パス>/bids-rtc/bin/server-entry.sh"` を付けて登録してください。
2. `~/web/bids-rtc/index.php` にゲートウェイを、同じフォルダに `.htaccess` を配置します。`.htaccess` は公開フォルダ内へのリクエストを内部で `index.php` に渡します。入口の変更はアプリの昇格とは別に扱います。既存サイトの公開フォルダは使用しないでください。
3. 公開フォルダ外の `~/bids-rtc/shared` に設定を置きます。[gateway.example.php](gateway.example.php) を `gateway.php` に、[config.example.php](config.example.php) を `config.php` と `staging.php` にコピーし、それぞれ実環境に合わせます。共有設定ディレクトリは700、秘密情報を含むファイルは600にします。
4. `gateway.php` に本番・ステージングのホスト名、テスターの固定IPと専用Firebase UID、ランダムなステージング鍵を設定します。ブラウザーは登録IPからアクセスします。Actionsはステージング鍵を送ります。ステージング用の署名鍵は本番と分けます。一般アクセスを許可する場合は `staging_public`、本番と同じFirebaseアカウントを許可する場合は `staging_allow_production_users` を `true` にします。両方を有効にしても、データ操作にはアプリの認証が必要です。APIはログインを許可されたユーザーのFirebaseトークンを検証し、`role: "admin"` が付いたユーザーに管理画面へのアクセスを許可します。Firebaseプロジェクトを共有する場合、管理者クレームは両環境で有効です。
5. 本番とステージングの接続先に同じMySQLを設定します。新規DBに `dev/db/init_sql/0_create_db.sql` と `1_dpop_replays.sql` を順番に適用します。Firebaseの承認済みドメインには両方を登録します。

公開APIのベースは `https://<host>/api` です。DPoPの `htu` にもこのパスが含まれます。画面のパスを直接開いた場合も、`index.php` が配信中のリリースの `index.html` を返します。アプリのアセットも `index.php` を経由し、`/static/<release_id>/...` にリリースIDを含めることで、切り替え直前に開かれたページが直前の版のファイルを取得できます。静的配信はビルド済みのアセットと日英の翻訳JSONに限定します。シンボリックリンクは配信せず、設定・鍵・バックエンドのソースは公開フォルダに置きません。ロリポップの実機では初回に `/api/`、`/static/...` と認証ヘッダーの動作を確認してください。

## GitHub Actions

FirebaseのWebアプリ用リポジトリ変数に `VITE_FIREBASE_API_KEY`、`VITE_FIREBASE_AUTH_DOMAIN`、`VITE_FIREBASE_PROJECT_ID`、`VITE_FIREBASE_APP_ID` を登録します。利用する場合は `VITE_FIREBASE_STORAGE_BUCKET`、`VITE_FIREBASE_MESSAGE_SENDER_ID`、`VITE_MEASUREMENT_ID` も登録します。

GitHubの環境 `lolipop-production` に下記を登録します。公開操作は `main` からのみ実行できます。

| 種別 | 名前 | 値 |
| --- | --- | --- |
| 変数 | `LOLIPOP_SSH_USER` | SSHのアカウント |
| 変数 | `LOLIPOP_URL` | 本番のHTTPSオリジン |
| 変数 | `LOLIPOP_STG_URL` | ステージングのHTTPSオリジン |
| シークレット | `LOLIPOP_SSH_KEY` | デプロイ専用のSSH秘密鍵 |
| シークレット | `LOLIPOP_KNOWN_HOSTS` | 確認済みの `[ssh.lolipop.jp]:2222` のknown_hosts行 |
| シークレット | `LOLIPOP_STG_KEY` | `gateway.php` と同じ32文字以上のランダム鍵。英数字、`_`、`-` を使います |

**Build and deploy to Lolipop** を手動実行します。

| 操作 | 動作 |
| --- | --- |
| `build` | ビルド・単体テスト・成果物作成。サーバーに接続しません。 |
| `stage` | 隔離DBでAPIのE2Eを実行し、成果物を候補として配置します。HTTPS経由で候補ID・API・画面・JSと設定ファイルのアクセス拒否を確認し、合格したリリースIDを実行サマリーに出します。 |
| `promote` | ステージング確認済みの `release_id` を指定して昇格します。再ビルドしません。 |
| `rollback` | 直前の本番リリースIDを指定して切り戻します。IDは前回の公開操作の実行サマリーに表示されます。 |

ステージングではCIのスモークチェック後にテスト用アカウントでログイン、クライアント登録、DPoP、SDP交換を確認してから `promote` を実行します。昇格や切り戻し後の本番スモークチェックに失敗すると、操作直前の参照先を復元します。初回昇格前の本番には公開リリースがありません。初回昇格後は次の候補が配置されるまで、ステージングでも同じリリースをステージング設定で配信します。

## 共有DBでのリリース規則

ステージングは本番と同じデータベースに接続します。本番と同じFirebaseアカウントを許可した場合、ステージングでそのユーザーのレコードを変更すると本番にも反映されます。テストには本番で使用していないデータを使ってください。全件削除や初期化を行うE2Eは、Actions内の使い捨てMySQLで実行します。共有DBのマイグレーションや復元は、このワークフローでは実行しません。

初回以降に非互換な変更をする場合は、まず新しいカラムやテーブルを追加し、旧版と新版のどちらも読み書きできる期間を設けます。データ移行や旧フィールドの削除は段階を分け、切り戻し期間が終わってから旧形式を廃止します。カラムだけでなく、トークン、鍵、保存データ形式も同じ条件で確認します。ステージングのアクセス制限は、共有DBを物理的に隔離するものではありません。

`~/bids-rtc/releases` には旧版が残ります。容量を整理するときは、`~/bids-rtc/state` の先頭3行（本番、切り戻し先、候補）の参照先と、配信中のアセットを保持してください。
