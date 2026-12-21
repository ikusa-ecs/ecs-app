<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Googleカレンダーに直接登録する（2026-11-02 baba決定）。鍵はコードに書かず .env に置く。
    // Google Cloud で「内部（ikusa.co.jp だけ）」のOAuthクライアントを作り、その番号と鍵を入れる。
    // リダイレクトURI＝ https://（ECSのドメイン）/google-calendar/callback 。空のあいだは連携ボタンを出さない。
    'google_calendar' => [
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
    ],

    // スタッフの請求書PDFを置く親フォルダ（2026-12-09 小沼さん）。この中に「提出月YYYYMM／戦／拠点」を作って置く。正本＝App\Support\StaffInvoiceDrive。
    'staff_invoice_drive' => [
        'parent_id' => env('STAFF_INVOICE_DRIVE_PARENT_ID', '1tqiJl9zaC5FiRBZE6x3JfvBs0iwuW7-C'),
    ],

    // 案件のドライブのフォルダを作る（2026-12-04 小沼さん・もとはGAS）。正本＝App\Support\ProjectDriveFolder。
    // 「どのコンテンツは、どの親フォルダに、どのひな形をコピーするか」の表は、ECSに写さずこのスプレッドシートのタブをその場で読む。
    //  sheet_id … 表のスプレッドシート／tab … タブの名前／range … 読む範囲（1行目が見出し：サービス・略称・運営ドライブ・運営シート…）
    'drive_folder' => [
        'sheet_id' => env('DRIVE_FOLDER_SHEET_ID', '1FajgrYWj0F6duk0DAmymiZL_GONotEH8_JXKKHqwpww'),
        'tab' => env('DRIVE_FOLDER_SHEET_TAB', 'データベース'),
        'range' => env('DRIVE_FOLDER_SHEET_RANGE', 'B1:L'),
        // すでにある案件のフォルダを探す場所（表示名 => フォルダID）。正本＝App\Support\DriveFolderLink（2026-12-21 小沼さん）
        'search_parents' => [
            '★大型・周年事業' => '1v1iIiWMJUxAPTQFYLi0t06TpLU9R4hEQ',
            '★周遊謎各種' => '1-cd8nCICGcCOLSq6smSgS-aQ9TFE-kwG',
        ],
    ],

    // Salesforce（SF）の商談を読む（2026-11-20）。鍵はコードに書かず .env に置く。正本＝App\Support\SfClient / SfPull。
    //  url           … 会社のSFのURL（https://〜.my.salesforce.com）。「SFの商談を開く」リンクにも使う。
    //  client_id / client_secret … SFの外部クライアントアプリ（接続アプリ）が出す鍵。連携専用ユーザー（見るだけ）で動く。
    //  from_date     … この開催日以降の商談だけ読む（2月分から始める＝2027-02-01）。
    // ⚠ 3つ（url・client_id・client_secret）がそろうまでは、自動の読み取りは何もしない。
    'salesforce' => [
        'url' => env('SF_URL', ''),
        'client_id' => env('SF_CLIENT_ID', ''),
        'client_secret' => env('SF_CLIENT_SECRET', ''),
        'api_version' => env('SF_API_VERSION', 'v62.0'),
        'from_date' => env('SF_FROM_DATE', '2027-02-01'),
    ],

    // チャットワーク。token は「鍵」なのでコードに書かず .env の CHATWORK_TOKEN に置く。
    //
    // ⚠ 部屋の既定値は**持たない**（2026-09-15 に消した）。
    //   それまで部屋番号を2つ既定値として書いていたが、これは GAS版から
    //   引き継いだ古い番号で、**いまは誰も入っていない部屋**だった。
    //   そのため「テスト送信完了」と出るのに、どこにも届かない（誰も見ていない部屋に
    //   投げていた）という状態になっていた。**送れたのに届かない**のがいちばん困る。
    //   決めていなければ送らない＝画面に「送り先が未設定です」と出るほうが安全。
    //
    // ⚠ 送り先は 共通設定 →「チャットワークの送り先」から決める（正本＝App\Support\ChatworkRooms）。
    //   .env でも上書きできるが、通常は画面で設定する（部屋IDは鍵ではないため）。
    'chatwork' => [
        'token' => env('CHATWORK_TOKEN'),
        'room' => env('CHATWORK_ROOM_ID', ''),
        'test_room' => env('CHATWORK_TEST_ROOM_ID', ''),
    ],

];
