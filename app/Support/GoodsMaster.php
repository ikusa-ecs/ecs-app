<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * 物品マスタ（コンテンツごとの持ち物リスト）を読む正本（2026-12-14 小沼さん）。
 *
 * もと＝Googleスプレッドシートの「物品マスタ」を書き出したもの＝ database/data/goods_master.json
 *   形：{ "タブ名": [[区分, 品名, 数の決め方], ...], ... }。タブ名＝サービス名。
 *   ⚠ 更新するときは、書き出し直したファイルで goods_master.json を上書きするだけ（ほかは直さなくてよい）。
 *
 * 使い道：「コンテンツのかぶり」（ContentOverlap）で、別のコンテンツでも同じ物品を使う案件が近い日に重なるのを見つける。
 *
 * 【決め】
 *  ・タブ名の末尾「_東」「_西」は外して1つにまとめる（東西の物品を合わせたもの＝和集合）。
 *  ・タブ → ECSのコンテンツは名前で結ぶ（空白・全角半角・大文字小文字は無視）。合わないタブは TAB_TO_CONTENT で手で結ぶ。
 *    ⚠ IDで結ばないのは、手元のDBと本番でコンテンツIDの中身がちがうため（ContentGenre の注意と同じ）。
 *  ・品名の表記ゆれは NFKC＋空白を消して同じとみなす。
 *  ・数える物品は3段がまえでしぼる（どこにでもある物でかぶりが埋まらないように）：
 *      1. 区分で外す（SKIP_CATEGORY_PREFIXES）… 音響は別画面「車・音響機材の空き」で押さえている
 *      2. どこにでもある物を言葉で外す（SKIP_ITEM_WORDS）＋品名が【todo】で始まる行（作業メモ）
 *      3. 例外（ALWAYS_COUNT＝必ず数える／NEVER_COUNT＝数えない）。品名そのもので書く。
 */
final class GoodsMaster
{
    /** データファイル（リポジトリの中・public には置かない）。 */
    public const PATH = 'database/data/goods_master.json';

    /** この言葉で始まる区分の行は数えない。⚠ 足すならここに1つ。 */
    public const SKIP_CATEGORY_PREFIXES = [
        'あそ研', '音響', '基本', '備品', '受付', 'D準備', '運営', '全体', 'その他', '設備', '衣装', '大阪', '対策', '3密対策', '装飾', '会場装飾', 'D', 'シナリオ',
    ];

    /** 品名にこの言葉が入っていたら数えない（どこの会場・コンテンツにもある物）。 */
    public const SKIP_ITEM_WORDS = [
        '椅子', '胡座椅子', '長机', '机', 'キャンプ机', 'おりたたみ机', 'ホワイトボード', 'モニター', 'プロジェクター', 'スクリーン',
        'ペグシル', '消しゴム', 'メモ用紙', '軍手', 'HDMI', 'バインダー', 'クリップボード', '運営マニュアル', 'タイムスケジュール', '台本', 'スタッフ飲み物',
        // のぼり棒・のぼり土台は、ほとんどのコンテンツで使うので入れるとかぶりが全部になる＝いったん外す（2026-12-15 小沼さん）
        'のぼり棒', 'のぼり土台',
        '延長コード', 'ドラムリール', '電源タップ', 'タコ足',   // 電源まわりはどこにでもある（2026-12-15 小沼さん「延長コードもださなくていい」→ドラムリール・タップも）
    ];

    /**
     * 消耗品（使い捨て・買い足す物）は数えない（2026-12-15 小沼さん「プラスチックスプーンとか消耗品はいらない」）。
     * 品名にこの言葉が入っていたら外す。⚠「乾電池」は入れない（「懐中電灯 ※乾電池×2」まで外れるため）＝電池は「電池セット」で外す。
     */
    public const CONSUMABLE_WORDS = [
        'スプーン', '割り箸', 'プラスチック皿', 'プラスチックコップ', 'プラコップ', '紙皿', 'ラップ', 'アルミホイル', 'ゴム手袋',
        'ウェットティッシュ', 'マスク', 'カイロ', '電池セット', 'セロテープ', 'ガムテープ', '新聞紙', 'ビニール袋', '紙スリッパ用紙',
        'アルコール', 'ボールペン', '水性ペン', 'マジック',
    ];

    /** 品名がこれで始まる行は物ではない（作業メモ）。 */
    public const SKIP_ITEM_PREFIX = '【todo】';

    /** 例外：上の決めで外れても必ず数える品名（品名そのまま。表記ゆれは自動で吸収）。 */
    public const ALWAYS_COUNT = [];

    /** 例外：上の決めで残っても数えない品名。 */
    public const NEVER_COUNT = [
        '氷', 'のり', 'シール',   // 消耗品（言葉で外すとほかの品名まで外れるので、品名そのもので外す）
        // 2026-12-15 物品マスタのタブ「かぶり確認（12/15）」で社内に確認して「外す」になった物（ケルヒャー・テントは残す）
        '空コンテナ',  '荷台',  'テーブルクロス',  'ストップウォッチ',  'クーラーボックス',  'ホイッスル',  '長テーブル',  'ござ',  'カッター',  '受付ここだよパネル',  'タイスケパネル',  'タイマー',
        'A1看板',  '受付のぼり',  '空気入れ',  'イーゼル',  'ブルーシート',  '救急セット',  'カラーコンテナ',  'STAFF腕章',  'パソコン',  'マグネット',  'はさみ',  '細いサインペン',  'ペン入れ',
        '水彩ペン',  'ペン置き場',  'コーンバー',  'コーン重り',  'コーン',  'カウンター',  'コーン＋重り',  'クリッカー',  '会場テント',  'カラーコーン',  'ミニコーン',  '色のぼり',  'ネクタイ',
        '通常のぼり（白）',  '通常のぼり（黒）',  '非常食',  '懐中電灯',  '戦場のぼり',  '謎予備ファイル',  '巻物',  '振り返りシート',  'おもちゃ',  '歯ブラシ',  'ジャケット',  '白Yシャツ',
        '革靴＞シックな靴',  '（MC）男性：革靴　　女性：パンプス',  'シート',  'お肉セット',  '紅茶セット',  'ヴァイオリン動画',  'ブレイクダンス動画',  'ワインセット',  'お水セット',  'チョコレートセット',
        'チョコレート用容器',  'ニス',  '万華鏡',  'スパンコール',  '和柄紙',  '台紙',  '缶バッヂ裏・表',  '透明フィルム',  'シーツ（黒）',  '手裏剣かご',  '太鼓',  'うちわキット',  'ビーズ',
        'かんざしキット',  'テグス',  'ケース',  '提灯キット',  'スポンジ',  'ルールシート',
        'ブロワー（電池式）', '空気入れ（ブロワー）',   // ブロワーは外す（ケルヒャーは残す）
    ];

    /**
     * タブ（_東/_西 を外した名前）→ ECSのコンテンツ名。名前がそのまま合うタブは書かなくてよい。
     * 本番の台帳の名前（ContentGenre::INITIAL）と手元の台帳の名前の両方を並べてよい（無い名前は無視される）。
     * ⚠ 結びたいタブが増えたらここに1行。
     */
    public const TAB_TO_CONTENT = [
        'チャンバラ合戦_施設・自治体' => ['チャンバラ'],
        'チャンバラ合戦_企業' => ['チャンバラ'],
        'チャンバラ合戦_子供笑顔' => ['チャンバラ'],
        'ある会議' => ['会議室', 'ある会議室'],
        '魔法学校' => ['魔法学校', '魔法学校からの脱出'],
        '捜査会議' => ['捜査会議', '混乱する捜査会議からの脱出'],
        '防災ヒーロー' => ['防災ヒーロー', '防災ヒーロー入団試験'],
        'チームビルディングBBQ_LH' => ['BBQ'],
        'チームビルディングBBQ_キラナ' => ['キラナガーデンBBQ'],
        'LINE謎_ヒラメキクエスト' => ['ヒラメキクエスト'],
        'サバ研(OODA)' => ['サバ研'],
        'ゴチバトル リアル' => ['ゴチ', 'ゴチバトル'],
        '格付けバトル リアル' => ['格付け', '格付けバトル'],
        '謎解き脱出_防災訓練' => ['先が見えない防災訓練', '先が見えない防災訓練からの脱出'],
        'チームビルディングクルーズ' => ['クルージング'],
        '本能寺' => ['本能寺', '燃え盛る本能寺からの脱出'],
        '燃え盛る本能寺からの脱出_子供笑顔' => ['本能寺', '燃え盛る本能寺からの脱出'],
        'SDGsワールドリーダーズ' => ['SDGsWL', 'ワールドリーダーズ'],
        '戦国ワークショップ' => ['戦国WS', '戦国ワークショップ'],
        'SDGsアドベンチャー' => ['SDGsAD', 'SDGsアドベンチャー'],
        'マダミス_青い月' => ['マダミス（青い月）'],
        'マダミス_赤いトランク' => ['マダミス（赤いトランク）'],
        'リーダーシップ グレートチーム' => ['グレートチーム'],
        'リアル探偵_消えた資料' => ['消えた資料'],
        'リアル探偵_大軍議' => ['大軍議'],
        'リアルコンセンサス_ジャングル' => ['ジャンサバ', 'ジャングルサバイバル'],
        'リアルコンセンサス_帰宅困難' => ['帰宅困難', '帰宅困難サバイバル'],
        'リアルコンセンサス_ゾンビ' => ['ゾンビパンデミック'],
        '謎めく学校からの脱出' => ['学校脱出', '謎めく学校からの脱出'],
        '秘密の会議室からの脱出' => ['秘密会議'],
        '戦国運動会_子供笑顔' => ['戦国運動会'],
        '防災運動会_子供笑顔' => ['防災運動会'],
        '縁日イベント' => ['縁日'],
        'ビジメシケータリング' => ['ケータリング'],
    ];

    /** @var array<string, array<int, array<int, string>>>|null テスト用の差し替え */
    private static ?array $fake = null;

    /** @var array<string, array<string, string>>|null コンテンツ名の形 → [品名の形 → 品名] */
    private static ?array $byContent = null;

    /** テストで中身を差し替える（null で元に戻す）。 */
    public static function fake(?array $tabs): void
    {
        self::$fake = $tabs;
        self::$byContent = null;
    }

    /** 名前どうし・品名どうしを合わせるときの形（NFKC・空白を消す・小文字）。 */
    public static function key(string $s): string
    {
        $s = class_exists(\Normalizer::class) ? (\Normalizer::normalize($s, \Normalizer::FORM_KC) ?: $s) : $s;
        $s = preg_replace('/[\s\x{3000}]+/u', '', $s) ?? $s;

        return mb_strtolower($s);
    }

    /** タブ名から「_東」「_西」を外した名前。 */
    public static function baseTab(string $tab): string
    {
        return preg_replace('/_(東|西)$/u', '', trim($tab)) ?? trim($tab);
    }

    /** そのタブが結ぶコンテンツ名（対応表に無ければタブ名そのまま）。 */
    public static function contentNamesOf(string $tab): array
    {
        $base = self::baseTab($tab);

        return self::TAB_TO_CONTENT[$base] ?? [$base];
    }

    /** 生のデータ（タブ名 → 行）。ファイルが無い・こわれているときは空（画面は止めない）。 */
    public static function tabs(): array
    {
        if (self::$fake !== null) {
            return self::$fake;
        }
        $path = base_path(self::PATH);
        if (! is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    /** その行（区分・品名）を数えるか。 */
    public static function counts(string $category, string $item): bool
    {
        $k = self::key($item);
        if ($k === '') {
            return false;
        }
        foreach (self::NEVER_COUNT as $n) {
            if (self::key($n) === $k) {
                return false;
            }
        }
        foreach (self::ALWAYS_COUNT as $a) {
            if (self::key($a) === $k) {
                return true;
            }
        }
        $cat = self::key($category);
        foreach (self::SKIP_CATEGORY_PREFIXES as $p) {
            if (str_starts_with($cat, self::key($p))) {
                return false;
            }
        }
        if (str_starts_with($k, self::key(self::SKIP_ITEM_PREFIX))) {
            return false;
        }
        foreach (array_merge(self::SKIP_ITEM_WORDS, self::CONSUMABLE_WORDS) as $w) {
            if (str_contains($k, self::key($w))) {
                return false;
            }
        }

        return true;
    }

    /**
     * コンテンツ名の形 → 数える物品（品名の形 → 最初に出てきた品名）。東西・別タブは合わせる。
     *
     * @return array<string, array<string, string>>
     */
    public static function byContent(): array
    {
        if (self::$byContent !== null) {
            return self::$byContent;
        }
        $out = [];
        foreach (self::tabs() as $tab => $rows) {
            if (! is_array($rows)) {
                continue;
            }
            $goods = [];
            foreach ($rows as $r) {
                $cat = (string) ($r[0] ?? '');
                $item = trim((string) ($r[1] ?? ''));
                if (self::counts($cat, $item)) {
                    $goods[self::key($item)] ??= $item;
                }
            }
            foreach (self::contentNamesOf((string) $tab) as $name) {
                $nk = self::key($name);
                $out[$nk] = ($out[$nk] ?? []) + $goods;
            }
        }

        return self::$byContent = $out;
    }

    /** そのコンテンツ名で数える物品（品名の形 → 品名）。リストが無ければ空。 */
    public static function goodsFor(string $contentName): array
    {
        return self::byContent()[self::key($contentName)] ?? [];
    }

    /** しぼったあとの物品の数（品名の形で数えた種類数・全タブ合わせて）。 */
    public static function countedTotal(): int
    {
        $all = [];
        foreach (self::byContent() as $goods) {
            $all += $goods;
        }

        return count($all);
    }

    /**
     * どのタブが台帳のコンテンツに結べたか（確かめる用）。
     *
     * @param  Collection|array  $contentNames  台帳のコンテンツ名
     * @return array{linked: array<string, array<int,string>>, unlinked: array<int,string>}  タブ名 → 結べた名前 ／ 結べなかったタブ名
     */
    public static function linkReport($contentNames): array
    {
        $have = [];
        foreach ($contentNames as $n) {
            $have[self::key((string) $n)] = (string) $n;
        }
        $linked = [];
        $unlinked = [];
        foreach (array_keys(self::tabs()) as $tab) {
            $hit = [];
            foreach (self::contentNamesOf((string) $tab) as $name) {
                if (isset($have[self::key($name)])) {
                    $hit[] = $have[self::key($name)];
                }
            }
            if ($hit) {
                $linked[(string) $tab] = $hit;
            } else {
                $unlinked[] = (string) $tab;
            }
        }

        return ['linked' => $linked, 'unlinked' => $unlinked];
    }
}
