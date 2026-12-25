<?php

// 「書いた文が、画面でプログラムとして動かないか」を調べるための下ごしらえ（2026-12-25 安全性の棚卸し）。
// 人が自由に書ける欄（氏名・備考・案件名・会場など）の後ろに、無害な目印のタグを足す。
// 画面が正しく作られていれば目印は「文字」として出る。タグとして現れたら、その画面は穴。
// ⚠ 使うのは prepare.mjs が作った試験用DBのコピーだけ。ふだんのDBを渡されたら止まる。
$path = $argv[1] ?? '';
if (basename($path) !== 'e2e.sqlite') {
    fwrite(STDERR, "試験用DB（e2e.sqlite）以外は触りません\n");
    exit(1);
}
$d = new PDO('sqlite:'.$path);
$d->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$mark = fn (string $c) => "'\"><xp-x data-c=\"$c\"></xp-x>";

// 空でも入れる（＝だれでも書ける文章の欄）
$fill = [
    'people' => ['name', 'name_kana', 'appeal', 'liked_contents', 'disliked_contents', 'strong_positions', 'weak_positions', 'client_rating', 'risk_notes',
        'planner_impression', 'height', 'shirt_size', 'shoe_size', 'prefecture', 'nearest_station', 'other_languages', 'online_tools_other', 'profile_note', 'rookie_note'],
    'projects' => ['project_name', 'client', 'agency', 'location', 'note', 'catering_note', 'publish_memo', 'assembly_detail', 'staff_belongings', 'staff_dresscode',
        'staff_notes', 'broadcast_owner_name', 'online_tool', 'operation_place', 'lodging', 'transport', 'audio_equipment', 'catering',
        'start_time', 'end_time', 'staff_meet_time', 'staff_leave_time', 'event_enter_time', 'event_start_time', 'event_end_time'],
    'contents' => ['content_name', 'short_name'],
    'applications' => ['note'],
    'assignments' => ['note', 'remark'],
    'shift_preferences' => ['note', 'day_note'],
    'staff_relations' => ['partner_name'],
    'person_histories' => ['target_name', 'old_value', 'new_value', 'person_name'],
    'project_histories' => ['project_name', 'old_value', 'new_value', 'person_name'],
    'error_reports' => ['message', 'detail', 'url', 'person_name', 'user_agent'],
    'project_finances' => ['memo'],
    'content_role_requirements' => ['note'],
    'staff_allowances' => ['note'],
    'staff_invoice_expenses' => ['memo'],
    'staff_invoice_items' => ['label', 'memo'],
    'staff_invoice_travels' => ['memo'],
    'staff_invoices' => ['return_comment'],
    // staff_billing_profiles（請求書の氏名・口座）は暗号にして入れてあるので、ここでは足せない（足すと読めずに500になる）
];

// 今月と来月の画面に出るように日付をちらし、公開もしておく。
$ids = $d->query('SELECT id FROM projects ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$up = $d->prepare('UPDATE projects SET start_date=?, staff_published=1, status=CASE WHEN rowid%2 THEN \'募集中\' ELSE status END WHERE id=?');
$as = $d->prepare('UPDATE OR IGNORE assignments SET date=? WHERE project_id=?');
foreach ($ids as $i => $id) {
    $day = date('Y-m-d 00:00:00', strtotime('today +'.($i % 20).' days'));
    $up->execute([$day, $id]);
    $as->execute([$day, $id]);
}
$d->exec("UPDATE sf_inbox_items SET status='pending', project_id=NULL WHERE rowid%2=0");

foreach ($fill as $table => $cols) {
    $have = array_column($d->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
    foreach ($cols as $c) {
        if (! in_array($c, $have, true)) {
            fwrite(STDERR, "列が無い：$table.$c\n");
            exit(1);
        }
        $d->prepare("UPDATE $table SET $c = COALESCE($c, '') || ?")->execute([$mark("$table.$c")]);
    }
}

// 配列（JSON）で持つ欄
foreach (['projects' => ['content_names', 'sales_owners'], 'people' => ['challenge_positions', 'online_tools']] as $table => $cols) {
    foreach ($cols as $c) {
        foreach ($d->query("SELECT id, $c AS v FROM $table")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $v = json_decode((string) $r['v'], true) ?: [];
            $v[] = '見本'.$mark("$table.$c");
            $d->prepare("UPDATE $table SET $c=? WHERE id=?")->execute([json_encode($v, JSON_UNESCAPED_UNICODE), $r['id']]);
        }
    }
}
// Salesforce の商談（中の文字を全部）
foreach ($d->query('SELECT id, payload FROM sf_inbox_items')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $p = json_decode($r['payload'], true);
    array_walk_recursive($p, function (&$v, $k) use ($mark) {
        if (is_string($v) && in_array($k, ['Name', 'kaijojusho__c', 'Videochat__c', 'Description'], true)) {
            $v .= $mark('sf.'.$k);
        }
    });
    $d->prepare('UPDATE sf_inbox_items SET payload=? WHERE id=?')->execute([json_encode($p, JSON_UNESCAPED_UNICODE), $r['id']]);
}
echo "[e2e] 目印のタグを入れた\n";
