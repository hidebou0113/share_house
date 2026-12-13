# 運用手順書

> ステータス: アプリの操作（住人の参加・退去、通知の停止、送信結果の確認など）は記載済み。本番サーバーに固有の手順（デプロイ、バックアップからの復元、サーバーの再起動、本番の PHP の更新）は、本番の構築（#55・#56）で追記する。
> 最終更新: 2026-12-13

## 前提

- 管理の操作は、当面は管理画面ではなく Artisan コマンドで行う（管理画面はフェーズ3）。
- コマンドの書き方は環境で変わる。この手順書では本番の書き方で記す。

| 環境 | 書き方 |
|---|---|
| 本番 | `php artisan <コマンド>`（アプリのディレクトリで実行） |
| ローカル | `./vendor/bin/sail artisan <コマンド>` |

- 日付はすべて日本時間の `YYYY-MM-DD`。当番の週は月曜日から始まる。
- 収集日は火曜・金曜（燃えるゴミ）と水曜（プラスチックゴミ）。通知は前日の 20:00〜22:50 に、その週の当番の個人 LINE に届く。

## 最初のアカウントを作る（運用開始時に 1 回）

```bash
php artisan app:create-user
```

名前・メールアドレスを入力し、役割に `master` を選ぶ。パスワードは画面に表示されない入力欄で、12 文字以上・英字と数字を含むものにする。マスターは 1 つだけ作れる。

ほかの管理者も同じコマンドで、役割に `admin` を選んで作る。管理者のログイン画面は `/admin/login`。

## 住人が参加する

1. アカウントを作る。役割に `resident` を選び、入居日を入力する。

   ```bash
   php artisan app:create-user
   ```

2. 当番に加える。`--week` には当番に入る最初の週の月曜日を指定する（入居日より前にはできない）。当番の順番の最後に入る。

   ```bash
   php artisan rotation:join resident@example.com --week=2026-12-14
   ```

3. 運用開始時だけ、最初の週と担当者を登録する。2 回目以降は不要（毎時 5 分に次の担当者が自動で決まる）。

   ```bash
   php artisan rotation:start --week=2026-12-14 --user=resident@example.com
   ```

4. 本人に次を伝える。
   - 住人のログイン画面 `/resident/login` と、仮のパスワード（ログイン後にパスワード再設定で変えてもらう）
   - LINE 連携の手順：公式アカウントを友だち追加し、何かメッセージを送る → 返ってきた「連携する」ボタンからログインして連携する。連携の状態は設定画面で確認できる

## 住人が退去する

```bash
php artisan rotation:leave resident@example.com --date=2026-12-31
```

- `--date` は退去日（家にいる最後の日）。その日まではログインでき、翌日からログインできなくなる。
- 退去日を含む週までは当番に入り、その次の週から順番を外れる。
- 担当がすでに決まった週にさかのぼる変更はできない（コマンドがエラーになる）。退去が分かったら早めに登録する。
- LINE 連携は、退去日の翌日 0:15 に自動で解除される（`line:unlink-moved-out`）。
- 退去した人がまた住む場合は、別のメールアドレス（例：`name+2@example.com`）で新しいアカウントを作る（#65 で決定）。

## 通知を止める・再開する

年末年始などで収集がない日は、その収集日の通知を止める。

```bash
php artisan duty:skip 2026-12-25 --reason=年末
php artisan duty:unskip 2026-12-25
```

止めた日も当番の週は進む（その週の担当者は変わらない）。

## 通知を確認する

- 明日の通知の内容（送らずに確認する）：

  ```bash
  php artisan duty:notify --dry-run
  ```

- 直近の送信結果：

  ```bash
  php artisan duty:status --limit=10
  ```

| 状態 | 意味 | 対応 |
|---|---|---|
| `sent` | 送信済み | なし |
| `pending` | 送信中（10 分ごとに最大 5 回まで再送する） | 22:50 まで待つ |
| `pending (not sent)` | 収集日になっても送れなかった | ログを確認する（下記）。担当者に直接伝える |
| `failed` | 送らなかった・送れなかった。理由は `Last error` に出る | 理由ごとに下表 |

| `Last error` の例 | 意味 | 対応 |
|---|---|---|
| `The assignee has not linked a LINE account.` | 担当者が LINE と連携していない | 本人に LINE 連携を案内する |
| `The assignee is not a resident on the collection day.` | 収集日に担当者が住人でない | 退去日と当番を確認する |
| `Gave up after 5 attempts. …` | 5 回送ってもつながらなかった | ログと LINE の障害情報を確認する |
| `LINE returned HTTP 429: …`（メッセージに monthly limit を含む） | LINE の月の送信上限に達した | LINE Official Account Manager で使用量を確認する |
| `LINE returned HTTP 401: …` など、そのほかの 4xx | 認証エラーなど | チャネルアクセストークン（`LINE_CHANNEL_ACCESS_TOKEN`）を確認する |

## 困ったとき

### 通知が届かない

1. `duty:status` で状態と `Last error` を見る。
2. 記録がない場合は、定期実行（cron の `schedule:run`）が動いているか確認する。`php artisan schedule:list` で登録内容を見られる。
3. アプリのログ `storage/logs/laravel.log` に警告が出ていないか見る。

### 今週の担当者が決まっていない

毎時 5 分に自動で決まる。すぐ決めたいときは手動で実行する。

```bash
php artisan rotation:assign
```

### パスワード再設定のメールが届かない

- メールはキューに入ってから、定期実行が毎分送る。送れなかったものは `failed_jobs` に残る。

  ```bash
  php artisan queue:failed
  php artisan queue:retry all
  ```

- 迷惑メールのフォルダも確認してもらう。

### ログインできないと言われた

- 住人は `/resident/login`、マスターと管理者は `/admin/login` から入る。違う画面からはログインできない。
- 退去日の翌日以降と、入居日より前はログインできない。
- パスワードを忘れた場合は、ログイン画面の「パスワードを忘れた場合」から再設定する。

## 管理者を追加・停止する

- 追加：`app:create-user` で役割に `admin` を選ぶ。
- 停止：画面と API は管理画面（フェーズ3、#61）で作る。それまでは、停止が必要になったらサーバーの管理者に相談する。

## 更新

- 依存パッケージの脆弱性は、GitHub Actions の週次の監査（dependency audit）で確認する。
- ローカルの PHP の更新手順は README の「PHPを更新する」を参照する。
- 本番の PHP とパッケージの更新手順は、本番の構築（#55・#56）で追記する。
