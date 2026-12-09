# カンバン型採用管理アプリ

採用担当者が、応募者の選考状況をカンバン形式で管理する Web アプリです。募集するポジションごとにボードを作り、応募者1人をカード1枚として、選考ステージの列の間をドラッグ&ドロップで動かします。

| 業務上の言葉 | 画面上の呼び方 | テーブル |
| --- | --- | --- |
| 採用担当者 | ユーザー | users |
| ポジション（1つの募集枠） | ボード | boards |
| 応募（1人の応募者の1ポジションへの応募） | カード | cards |
| 選考ステージ | 列 | statuses |

## 主な機能

- **ユーザー登録・ログイン・ログアウト**：ログインしていないと、どの画面も開けません
- **ボード**：作成・一覧・名前の変更・削除。一覧には、ボードごとの選考ステージ別の人数と更新日時を出します。削除の前に、一緒に消えるカードの枚数を確認ダイアログで出します
- **カード**：作成・編集・削除をモーダルで行います。カードには応募者名・メモ・更新日時を出します
- **列**：書類選考 / 一次面接 / 最終面接 / 内定 / 不採用・辞退 の5列で固定です。選考が終わった応募は削除せず「不採用・辞退」に移して記録を残します
- **ドラッグ&ドロップ**：列をまたぐ移動と、列の中の並べ替え。画面にすぐ反映し、保存に失敗したら元の位置に戻して画面下に知らせます
- **他人のボードは開けない**：URL や API を直接指定しても 404 を返します

ボードとカードの操作は、ページを移らずに API（JSON）と通信して画面に反映します。

## 使用技術

| 領域 | 技術 |
| --- | --- |
| サーバサイド | PHP 7.3、FuelPHP 1.8 |
| データベース | MySQL 8.0 |
| フロントエンド | knockout.js 3.5.1、fetch API、HTML5 Drag and Drop API、`<dialog>` |
| スタイリング | Tailwind CSS 4 |
| テスト | PHPUnit 5.7 |
| 開発環境 | Docker Compose |

## 起動方法

手順3からは `docker` ディレクトリで実行します。Git Bash では、`-w` を使うコマンドの先頭に `MSYS_NO_PATHCONV=1 ` を付けます。

1. **リポジトリをクローン**
   ```bash
   git clone <リポジトリURL>
   ```

2. **dockerディレクトリに移動**
   ```bash
   cd <クローンしたディレクトリ>/docker
   ```

3. **Dockerイメージのビルド**
   ```bash
   docker compose build
   ```

4. **コンテナの起動**
   ```bash
   docker compose up -d
   ```
   PCの3306番をほかの MySQL が使っていると、`ports are not available: exposing port TCP 0.0.0.0:3306` のエラーになり、コンテナが起動しません。そのときは、dbのポートをPCに公開しない上書きファイル `compose.noport.yml` を足して起動します。
   ```bash
   docker compose -f docker-compose.yml -f compose.noport.yml up -d
   ```

5. **テーブルを作る**

   開発用DB `fuelphp` に、users・boards・statuses・cards のテーブルを作ります。
   ```bash
   docker compose exec -w /var/www/html/my_fuel_project app php oil refine migrate
   ```

6. **ブラウザで http://localhost にアクセス**
   ログイン画面が表示されます。「新規登録」からアカウントを作ると、ボード一覧を使えます。

## ディレクトリ構成

```
├── docker/
│   ├── docker-compose.yml         # PHP 7.3 + MySQL 8.0
│   ├── compose.noport.yml         # db のポート公開を外す上書き
│   └── Dockerfile                 # app コンテナ
├── tailwind/input.css             # Tailwind の入力
├── fuel/app/
│   ├── bootstrap.php              # Cookie・Input・MySQLi 接続クラスの差し替え
│   ├── classes/
│   │   ├── guard.php              # ログイン・CSRF トークンの確認
│   │   ├── cookie.php             # Cookie に SameSite を付ける
│   │   ├── input.php              # API で JSON の本文を確かめる
│   │   ├── httpjsonexception.php  # API のエラーを JSON で返す例外
│   │   ├── httpredirectexception.php # 画面を別のページへ転送する例外
│   │   ├── database/mysqli/connection.php # 接続直後に MySQL のタイムゾーンを日本時間にする
│   │   ├── controller/
│   │   │   ├── base.php           # 画面用の基底。before() でログイン・CSRF を確認
│   │   │   ├── auth.php           # 登録・ログイン・ログアウト
│   │   │   ├── boards.php         # ボード一覧・カンバン画面
│   │   │   ├── error.php          # 404 画面
│   │   │   └── api/
│   │   │       ├── base.php       # API 用の基底。before() でログイン・CSRF を確認
│   │   │       ├── boards.php     # ボードの API
│   │   │       └── cards.php      # カードの API
│   │   ├── model/                 # user・board・card・status
│   │   └── kanban/cardmover.php   # namespace Kanban。カードの移動と並び順の振り直し
│   ├── config/
│   │   ├── config.php             # 言語・CSRF トークンの有効期限・Cookie の属性
│   │   ├── db.php                 # 文字コード・タイムゾーン
│   │   ├── session.php
│   │   ├── routes.php
│   │   └── kanban.php             # 選考ステージごとの表示色
│   ├── lang/ja/validation.php     # 入力チェックの日本語メッセージ
│   ├── migrations/                # テーブル作成と statuses の初期データ
│   ├── tests/                     # PHPUnit
│   └── views/                     # 画面
└── public/
    ├── .htaccess                  # index.php への書き換え・セキュリティヘッダー
    └── assets/
        ├── js/ui.js               # API の呼び出し・ダイアログ・トーストなど
        ├── js/boards.js           # ボード一覧の ViewModel
        ├── js/board.js            # カンバン画面の ViewModel
        └── css/app.css            # Tailwind のビルド結果
```

## テスト（PHPUnit）
テストは `php oil test` で実行します。

以下のコマンドは `docker` ディレクトリで実行します。Git Bash では先頭に `MSYS_NO_PATHCONV=1 ` を付けます。

1. **テスト用DBを作る**
   ```bash
   docker compose exec db mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS fuelphp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   ```

2. **テスト用DBにテーブルを作る**
   ```bash
   docker compose exec -e FUEL_ENV=test -w /var/www/html/my_fuel_project app php oil refine migrate
   ```

3. **テストを実行する**
   ```bash
   docker compose exec -w /var/www/html/my_fuel_project app php oil test
   ```
   最後に `OK (... tests, ... assertions)` と出れば成功です。

## ログについて
- **アクセスログ**: Dockerのコンテナのログ
- **FuelPHPのエラーログ**: /var/www/html/my_fuel_project/fuel/app/logs/
  - 年月日ごとにログが管理されている
  - tail -f {見たいログファイル}でログを出力

## MySQL の接続情報
- **ホスト**: `localhost`
- **ポート**: `3306`
- **ユーザー名**: `root`
- **パスワード**: `root`
- **データベース名**: `fuelphp`

## ライセンス表記
- **knockout.js 3.5.1**（`public/assets/js/knockout-3.5.1.js`）：MIT License
- **Tailwind CSS**（ビルド結果の `public/assets/css/app.css`）：MIT License
- **Feather Icons**：鉛筆（編集）と警告の三角のアイコンは、Feather Icons（https://feathericons.com 、MIT License）の形を元にしています
