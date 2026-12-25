<?php

namespace App\Support;

/**
 * 確度（ヨミ）の選択肢（正本）。案件登録（project_form）の選択肢と同じ並び。
 * アサイン表の頭の札から選び直すとき（2026-12-25 小沼さん「Aヨミとかも選べるようにしてほしい」）に使う。
 */
class ProjectYomi
{
    public const ALL = ['確定', 'Aヨミ', 'Bヨミ', 'Cヨミ'];
}
