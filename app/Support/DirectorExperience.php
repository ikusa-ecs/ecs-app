<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Project;

/**
 * 「この人は、この案件のコンテンツに入ったことがあるか」の正本（2026-12-15 小沼さん）。
 *
 * 【なぜ要るか】
 * 未経験の人をDにすると、現場で回せずに困る。そこで、Dにしようとしたとき
 * 「○○さんは「△△」が未経験です。それでもDにしますか？」と確かめる窓を出す。
 * ⚠ 止めるのではなく**確かめるだけ**（OKならそのままDにできる）。研修としてわざと入れることもあるため。
 *
 * 【「経験あり」とみなすもの（どれか1つでも当てはまれば経験あり）】
 *  ① 名簿で手入力した「経験のあるコンテンツ」（people.experienced_contents）に入っている
 *  ② 名簿の「D経験のあるコンテンツ」（people.director_contents）に入っている
 *  ③ 実際に出たことがある（役割は問わない＝FC・OP・Dなど何でも）。
 *     数え方は経験回数の正本 ExperienceCount をそのまま使う（確定・開催日が過ぎた・キャンセルでない）。
 *     ⚠ ここで数え方を作り直さない（2つあると、経験回数の画面と食い違う）。
 *
 * 【案件のコンテンツ名】
 *  ProjectContentName::names() を使う（入力された名前 → 無ければ台帳の名前）。
 *  ⚠ コンテンツが決まっていない案件（空）は確かめようがないので「未経験」にしない＝窓を出さない。
 *
 * 【名前の比べ方】
 *  前後の空白・全角/半角スペースを取り除いて比べる（「謎解き 脱出」と「謎解き脱出」を同じとみなす）。
 *  ⚠ ExperienceCount はコンテンツ名が無い昔の案件を「案件名（A・B）」で数えるので、
 *    「・」で分けたそれぞれも経験ありとして扱う（かえって窓が出すぎないように）。
 *
 * ⚠ 使う場所＝Dを手で決める画面（D決め・アサイン表・日別ボード・案件一覧・案件別アサイン）。
 *   画面からは GET /director-experience で聞く（窓を出す部品＝partials/director_experience_js）。
 *   取込・自動アサイン・保守のコマンドは止めない（人が見ていないため）。
 */
final class DirectorExperience
{
    /**
     * その人がまだ入ったことのない、その案件のコンテンツ名（無ければ空配列＝窓を出さない）。
     *
     * @return list<string>
     */
    public static function inexperiencedContents(Person $person, Project $project): array
    {
        $names = self::projectContents($project);
        if ($names === []) {
            return [];   // コンテンツ未定＝確かめようがないので出さない
        }

        $known = self::experiencedSet($person);

        $missing = [];
        foreach ($names as $name) {
            if (! isset($known[self::normalize($name)])) {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    /** 未経験のコンテンツが1つでもあるか。 */
    public static function isInexperienced(Person $person, Project $project): bool
    {
        return self::inexperiencedContents($person, $project) !== [];
    }

    /**
     * 案件のコンテンツ名（重複なし・空と「未定」は除く）。
     *
     * @return list<string>
     */
    public static function projectContents(Project $project): array
    {
        $out = [];
        $seen = [];
        foreach (ProjectContentName::names($project) as $name) {
            $name = trim((string) $name);
            $key = self::normalize($name);
            // 「未定」はコンテンツではない（決まっていない印）。
            if ($key === '' || $key === '未定' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $name;
        }

        return $out;
    }

    /**
     * その人が経験ありのコンテンツ名（比べやすい形 => true）。
     *
     * @return array<string, true>
     */
    private static function experiencedSet(Person $person): array
    {
        $set = [];
        $add = function ($name) use (&$set) {
            $key = self::normalize((string) $name);
            if ($key !== '') {
                $set[$key] = true;
            }
        };

        // ①② 名簿の手入力
        foreach ([$person->experienced_contents, $person->director_contents] as $list) {
            foreach (is_array($list) ? $list : [] as $name) {
                $add($name);
            }
        }

        // ③ 実際に出た（役割は問わない）。数え方の正本＝ExperienceCount。
        foreach (ExperienceCount::forStaff((string) $person->id)['byContent'] as $row) {
            $add($row['name']);
            // 昔の案件は「A・B」の案件名で数えられているので、分けたものも経験ありにする。
            foreach (explode(ProjectContentName::SEPARATOR, (string) $row['name']) as $part) {
                $add($part);
            }
        }

        return $set;
    }

    /** 比べるための形（前後の空白と、全角・半角のスペースを取る）。 */
    public static function normalize(string $name): string
    {
        return str_replace([' ', '　', "\t"], '', trim($name));
    }
}
