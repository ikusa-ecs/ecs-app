# ECS API v1：イベント情報（読むだけ）

2026-12-02 第一弾。社内のほかのシステムがECSのイベント情報を読むためのものです。書き込みはできません。

## 鍵
- ECSの「Administrator（管理）→ 🔑 外のシステムとの連携」で、システムごとに1本発行します（表示は発行直後の1回だけ）。
- 送るときは、リクエストのヘッダーに `Authorization: Bearer ecs_xxxxx` を付けます。
- 鍵がない・違う・止めた鍵 → `401`
- 1分に60回まで（超えると `429`）
- 使われるたびに「いつ・どのシステムが・何を見たか」がECSのログに残ります。

## 一覧
`GET /api/v1/events?from=2026-12-01&to=2026-12-31&office=東京`

| パラメータ | 意味 | 省略したとき |
|---|---|---|
| from | 開始日（YYYY-MM-DD） | 今日 |
| to | 終了日（YYYY-MM-DD） | from の30日後 |
| office | 拠点（東京・名古屋 など） | 全拠点 |

- 期間は366日以内です。
- to が from より前、または366日を超えると `422` が返ります。
- 返り値：`{ from, to, office, count, events: [ … ] }`

## 1件
`GET /api/v1/events/{id}`

- 返り値：`{ event: { … } }`
- 無い・中止の案件 → `404`

## event の中身
| 項目 | 意味 |
|---|---|
| id | 案件ID |
| date | 開催日 |
| date_type | 本番／前日設営／リハ／予備日 |
| parent_id | 連日・設営・リハのとき、つながる案件ID（無ければ null） |
| office | 拠点 |
| company | 企業名（クライアント） |
| content_name | コンテンツ名 |
| project_name | 案件名 |
| time.staff_meet | スタッフ集合 |
| time.staff_leave | スタッフ解散 |
| time.event_enter | お客様入場 |
| time.event_start | イベント開始 |
| time.event_end | イベント終了 |
| time.event_time_tbd | イベント時刻が未定か |
| venue.name_and_address | 会場（「会場名　住所」） |
| venue.prefecture | 都道府県 |
| venue.city | 市区町村 |
| required_count | 必要人数 |
| director | Dの名前 |
| sub_director | SDの名前 |
| director_id / sub_director_id | D・SDのECSの社員ID（名簿CSVの「ECSの社員ID」と同じ。未定は null）。人を見分けるときは名前でなくこちらを使う |
| staff | 確定スタッフ `[{ name, role }]`（仮は含まない） |
| dispatch_count | 派遣の人数（キャンセル以外の合計） |
| transport | 車両 |
| audio_equipment | 音響 |

## 出さないもの
- 中止になった案件
- 仮のスタッフ
- スタッフの連絡先・住所・口座などの個人情報
- お金（売上・経費など）の情報

## 作り（ECSの担当者向け）
- 門：`app/Http/Middleware/ApiClientToken.php`
- 出口：`app/Http/Controllers/Api/EventController.php`
  - 外に出る項目は `toArray()` に書いたものだけです。DBに列を足しても、ここに書かなければ外には出ません。
- 鍵の台帳：`api_clients` テーブル
  - 鍵そのものは保存しません。元に戻せない形（sha256）にしたものだけを持ちます。
- テスト：`tests/Feature/ApiEventsTest.php`
