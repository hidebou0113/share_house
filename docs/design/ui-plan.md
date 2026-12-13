# UI・デザイン方針と実装計画

> ステータス: 段階1（トークン、フォント、基本スタイル、共通コンポーネント）は実装済み（#45）。段階2（ルーター、画面の外枠、ログイン画面）は実装済み（#46）。段階3（LINE 連携画面）は実装済み（#49、#50）。それ以外は計画。決定事項は「決定済み」、未決定事項は「未決定」と明記する。
> 最終更新: 2026-12-13

## 前提

- 計画を立てた時点（2026-12-12）のフロントエンドは、React の動作確認用のヘルスチェック画面のみだった。そのため本計画は「既存UIの改善」ではなく、「デザインシステムを最初から作る」計画である。
- MVP（v0.1）の最優先は LINE 通知であり、UI はその妨げにならない順序で進める。

## デザインコンセプト

- 参考: [Linear](https://linear.app/)。余白、タイポグラフィ、情報設計、ナビゲーション、コンポーネントの統一感を参考にする。見た目は模倣しない。
- 業務ツールのような無機質さではなく、住人が日常的に使うアプリとしての清潔感・親しみやすさ・落ち着きを持たせる。
- ライトモードのみ（ダークモードは対象外。トークン化しておけば後から追加できる）。

### 避けるもの

過度なグラデーション・影・立体感、大きすぎる角丸、意味のない装飾やイラスト、カラフルな配色、すべてをカードで囲むレイアウト、不要なグラフや統計、管理画面テンプレート風・AI生成サイト風の画一的な見た目。

## デザイントークン

Tailwind CSS v4 の `@theme`（`resources/css/app.css`）を唯一の定義場所とする。

### カラー

| トークン | 値 | 用途 |
|---|---|---|
| `background` | `#F8FAF9` | ページ背景 |
| `surface` | `#FFFFFF` | パネル・入力欄の背景 |
| `primary` | `#39836A` | 主要ボタン、アクティブなナビ、重要情報 |
| `primary-hover` | `#2D6B56` | ホバー、薄緑背景上の文字 |
| `primary-light` | `#E7F2EC` | 選択中のナビ、自分の当番の強調 |
| `border` | `#E2E8E4` | 区切り線・パネルの枠（装飾目的） |
| `border-strong` | `#7C8C83` | 入力欄の枠（UI部品として 3:1 以上が必要なため） |
| `text-primary` | `#1F2937` | 本文 |
| `text-secondary` | `#64748B` | 補足 |
| `danger` / `danger-light` | `#B42318` / `#FEF3F2` | エラー |
| `warning` / `warning-light` | `#B54708` / `#FFFAEB` | 警告、通知休止日 |
| `info` / `info-light` | `#175CD3` / `#EFF8FF` | お知らせ（LINE未連携など） |
| `success` / `success-light` | `#2D6B56` / `#E7F2EC` | 成功（primary 系を流用） |

緑は、ボタン、アクティブなナビ、重要情報に限定して使う。

### コントラスト比（WCAG 2.x で計算済み）

| 組み合わせ | 比 | ルール |
|---|---|---|
| 白文字 × primary | 4.54 | OK（ボタン） |
| primary 文字 × surface | 4.54 | OK。緑の文字は白い背景の上でのみ使う |
| primary 文字 × background | 4.33 | NG（小さい文字には使わない） |
| primary 文字 × primary-light | 3.96 | NG。薄緑の上の文字は `primary-hover`（5.47）にする |
| text-secondary × surface / background | 4.76 / 4.54 | OK |
| text-secondary × primary-light | 4.15 | NG。薄緑の上に補足文字を置かない |
| border × surface | 1.24 | 区切り線専用。入力欄の枠には `border-strong`（3.54）を使う |
| 各セマンティック色の文字 × 対応する薄い背景 | 5.2〜6.05 | OK |

状態は色だけで伝えず、必ずアイコンとテキストを添える。

### そのほかのトークン

- 角丸: `sm` 8px（入力欄・ボタン）、`md` 10px（パネル）、`lg` 12px（モーダル）
- 影: ドロップダウンなど重なる要素用の `overlay` 1種類のみ。パネルは影ではなく枠線で区切る
- 余白: Tailwind 標準の 4px 刻み。セクション間は 32〜48px と広めにとる
- トランジション: 120〜160ms。色・背景・枠線の変化のみ。`prefers-reduced-motion` では無効にする

## タイポグラフィ

- **決定済み**: 英数字は Inter を Web フォントとして読み込み、日本語は端末のフォント（iOS/macOS はヒラギノ、Android は Noto Sans JP）を使う。Noto Sans JP の Web フォントは容量が大きいため読み込まない。
- サイズ: 本文 14px（スマホは 15px）、ラベル 13px、補足 12px、見出し 20 / 24px、ダッシュボードの最重要行 28〜32px
- ウェイト: 400 / 500 / 600 の3種類だけ
- 日本語の行間は 1.7。日付と数字は `tabular-nums` で桁をそろえる

## アイコン

`lucide-react`（使ったアイコンだけがバンドルに含まれる）。

## 共通コンポーネント

| コンポーネント | 概要 |
|---|---|
| `Button` | primary / secondary / ghost / danger の4種、サイズ sm / md |
| `Field` | ラベル、補足、エラーを束ねる。中身は `Input` / `Select` |
| `Badge` | ゴミの種類、通知の状態 |
| `Notice` | info / warning / danger / success の帯 |
| `NavItem` | 表示中のページに `aria-current="page"` を付け、薄緑の背景と濃緑の文字にする |
| `Avatar` | 名前の頭文字 |
| `List` / `ListRow` | 区切り線で分けた一覧 |
| `Section` | 見出しと余白だけの区切り。枠で囲まないのが基本 |
| `EmptyState` / `Skeleton` | データがないとき / 読み込み中 |

状態表現の統一: ホバーは背景を一段濃く、キーボード操作のフォーカスは 2px の primary の輪（`focus-visible`）、無効は不透明度 50% にしてカーソルを変える。

## 住人ダッシュボード

情報の優先順位（文字の大きさと余白で差をつける）:

1. **今週のあなたの状況**（最上部・大きく）
   - 自分が当番: 「今週はあなたが当番です」を薄緑の帯で表示する。画面内で緑の面積が最も大きいのはここだけにする。
   - 当番でない: 「今週の当番は ○○さん」と頭文字の丸、および自分の次の当番（例:「1月13日からの週（3週間後）」）。
2. **次の収集**
   - 「明日 12/15（火） 燃えるゴミ」のように、相対的な日付表現を先に出す。
   - ゴミ出しの時間は、当面は画面に直接書いた固定の文言で表示する（**決定済み**。設定値として持つのは必要になってから）。
   - 通知を止めた日は warning の帯で「この日は通知しません：理由」と表示する。
3. **今後の予定**
   - 4週間分を1行1週で並べる（週、担当者、収集日）。自分の週は太字にし、左に緑の線を引く。
   - 来週以降の担当は保存済みの記録ではなく計算した見込みなので、「予定」と表示する（**決定済み**: 見せてよい。住人同士で交換したことは住人同士でわかればよい）。

LINE 未連携のときは、最上部に info の帯で「LINE連携をすると当番の通知が届きます」と連携ボタンを出す。

出さないもの: グラフ、集計の数字、イラスト。

## レスポンシブ方針

- **スマホ（1024px 未満）**
  - 上に細いヘッダー（ページ名のみ）、下に固定ナビ（ホーム / 予定 / 設定）。設定の中に LINE 連携とアカウントを置く。
  - `env(safe-area-inset-bottom)` で iPhone の画面下端を避け、タップできる領域は 44px 以上にする。
  - 1列で 1 → 2 → 3 の順に並べ、主なボタンは画面の下半分に置く。
- **PC（1024px 以上）**
  - 左に幅 220px のサイドバー、本文は最大幅 960px で中央寄せ。
  - ダッシュボードは2列（左に 1・2、右に 3）。
- **管理者の画面**
  - 管理者アカウントと住人アカウントは分ける方針なので、役割を切り替えるメニューは不要。
  - PC 利用を前提に作る（ナビ: 住人 / ローテーション / 通知の休止 / 通知の履歴）。スマホでは崩れずに見られれば十分とする。

## アクセシビリティ

`lang="ja"`、本文へのスキップリンク、見出し階層、`aria-current`、`focus-visible`、`prefers-reduced-motion`、色だけに頼らない状態表現、タップ領域 44px 以上。

## 変更対象ファイル（予定）

既存のファイルを変更:

- `resources/css/app.css`: トークンと基本スタイル。手書きクラスを削除する
- `vite.config.js`: フォントを Instrument Sans から Inter に変更する
- `resources/views/welcome.blade.php`: `app.blade.php` に改名し、`theme-color` を追加する
- `routes/web.php`: `/login`、`/resident/*`、`/admin/*` を React に任せる（既存の API は変更しない）
- `resources/js/app.tsx`: ルーターを導入する
- `resources/js/ShareHouseApp.tsx` とそのテスト: レイアウトの部品に置き換える
- `package.json`: `lucide-react` と `@tanstack/react-router` を追加する

新しく作成（`resources/js/` 配下）:

- `components/ui/*`: 共通コンポーネント
- `layouts/`: `AppShell`、`Sidebar`、`BottomNav`
- `pages/`: ログイン、住人ダッシュボード、LINE 連携、管理者画面
- `lib/api.ts`: API 呼び出しと Sanctum の CSRF 準備（`/sanctum/csrf-cookie`）

バックエンド: ダッシュボード用の API（`GET /api/resident/dashboard`）を担当確定の実装以降に追加する。

## 段階的な実装計画

| 段階 | 内容 | 前提 |
|---|---|---|
| 0 | ダッシュボードのモックアップ（スマホ / PC）と部品一覧を作り、確認する | なし |
| 1 | トークン、フォント、基本スタイル、共通コンポーネント（実装済み: `resources/css/app.css`、`resources/js/components/ui/`）、開発用の部品見本ページ（未着手） | なし |
| 2 | 画面の外枠、ルーター、ログイン画面（既存の login / me API を使う） | 段階1、管理者・住人アカウントの分離 |
| 3 | LINE 連携画面 | LINE 連携の Issue |
| 4 | 住人ダッシュボードとその API | 担当確定・収集日の Issue |
| 5 | 管理者画面、招待メール | v0.1 完了 |

### 着手時期（決定済み）

v0.1 は「住人にゴミ当番の LINE 通知が実際に届く最初のリリース」であり、その間 Web 画面はほとんど作らない。UI は v0.1 の流れを妨げない範囲で、次の順に入れる。

1. 管理者・住人アカウントの分離、当番の参加期間、週ごとの担当の確定、収集日と通知の休止（バックエンドのみ）
2. **段階1・2**: LINE 連携の Issue の直前に行う。ログイン後に LINE 連携する画面が必要になるため。
3. **段階3**: LINE 連携の Issue と同時に行う。
4. 通知の送信、デプロイ（v0.1 完了）
5. **段階0・4・5**: v0.1 の後に行う。モックアップ（段階0）はダッシュボードを作る前に作成する。

## ルーター（決定済み: TanStack Router）

**決定（2026-12-13、#46）**: TanStack Router（`@tanstack/react-router`）を、ファイルベースではなくコードでルートを定義する方式で使う。

- 理由: リンク先のパス、URL のパラメータ、検索パラメータがそのまま型チェックされ、存在しないページへのリンクは `npm run typecheck` で見つかる。画面数が少ないので、React Router と比べた情報量の差は問題にならない。
- コードでの定義を選んだ理由: ファイルベースのルーティングは Vite プラグインとルートの自動生成ファイルが必要になる。画面数が少ないうちはコードで定義するほうが構成が小さい。

### 画面の構成（実装済み）

| パス | 表示できるアカウント | それ以外のとき |
|---|---|---|
| `/` | — | ログイン済みなら各自のホーム、未ログインなら `/login` に移動 |
| `/login` | 未ログイン | ログイン済みなら各自のホームに移動 |
| `/resident`、`/resident/schedule`、`/resident/settings` | 住人 | 未ログインは `/login`、管理者は `/admin` に移動 |
| `/admin` | 管理者 | 未ログインは `/login`、住人は `/resident` に移動 |

- `routes/web.php` は、上のパスとその下の階層に `resources/views/app.blade.php` を返すだけにする。画面の切り替えはブラウザの中でルーターが行う。
- ログイン中のアカウントは、最初の画面表示で `GET /api/me` から 1 回だけ読み込み、ログインとログアウトのときに入れ替える（`resources/js/lib/auth.ts`）。
- 画面での移動の制限は使い勝手のためのもので、権限の判断ではない。権限は Laravel の API が判断する（`docs/architecture/authentication.md`）。
- ログアウトに失敗したときは、ログイン状態のまま画面に残ってエラーを表示する。共用の端末で「ログアウトしたつもり」にならないようにするため。
- ホーム、予定、管理者のホームは、まだ「準備中」の表示だけ。中身は段階4・5で作る。
- `/line/link` は LINE から開く連携ページ（段階3）。設定画面の「LINE 連携」で、連携の状態、友だち追加から連携までの手順、連携の解除を扱う。解除は確認を1回挟む。
- 友だち追加の URL は `VITE_LINE_FRIEND_URL` で渡す。未設定のときは、手順をリンクなしの文章で出す。
- `GET /api/me` は `line_linked`（連携済みかどうか）だけを返し、LINE のユーザー ID は画面に渡さない。

### ルーター検討メモ（2026-12-12 時点）

- React 公式は、新規アプリにはフレームワークを推奨している。ビルドツール（Vite など）から始める場合、ルーティングは自分でライブラリを選ぶ必要がある。
  - [Creating a React App](https://react.dev/learn/creating-a-react-app)
  - [Build a React app from Scratch](https://react.dev/learn/build-a-react-app-from-scratch)
- React Router は v8（2026年6月リリース）が最新。Declarative / Data / Framework の3モードがあり、機能は順に積み上がる。
  - [Picking a Mode](https://reactrouter.com/start/modes)
  - [Changelog](https://reactrouter.com/changelog)
- TanStack Router は、ルートのパラメータや検索パラメータを型として推論できることが強み。React Router は利用者が多く、情報も豊富。
  - [TanStack Router: Comparison](https://tanstack.com/router/latest/docs/framework/react/comparison)
- Laravel 公式の React スターターキットは Inertia を使っており、ルーティングは Laravel 側で行う。本プロジェクトは「React SPA + Sanctum API」の構成をすでに採用しているため、Inertia への変更は構成の変更になる。
  - [Starter Kits (Laravel 13.x)](https://laravel.com/docs/13.x/starter-kits)
