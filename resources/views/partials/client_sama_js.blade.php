{{-- 会社名の「様」（2026-12-10 小沼さん「会社名の後は絶対に様」「検索で様が入っていても検索かけれるように」）。
     正本は App\Support\ClientName::withSama / stripForSearch。JSで会社名を出す・探す画面はこの2つを使う。
     layouts/app に入っているので、その画面では書かなくてよい。layouts/app を使わない画面（staff_portal など）は @include する。
     ⚠ LINEのグループ名・CSV出力・見比べ用のキーには使わない。 --}}
<script>
  // 画面に文字として出す（2026-12-25 安全性の棚卸し）。innerHTML などHTMLを組み立てる所に、人が書いた値・DBの値を入れるときは必ず通す。
  // 通さないと、氏名や備考に書かれたタグがプログラムとして動く。見張り＝tests/e2e の npm run poison（全画面）。
  // ⚠ 2回通すと &amp; がそのまま見える。textContent・value= への代入には要らない。
  window.ecsEsc = function (v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };
  // 人に見せる会社名＝末尾に「様」。すでに「様」「御中」が入っていれば重ねない。空・「顧客名なし」「未定」などには付けない。
  window.ecsSama = function (name) {
    var s = String(name == null ? '' : name).replace(/^[\s　]+|[\s　]+$/g, '');
    if (!s) return '';
    if (/様|御中|さま$|サマ$/.test(s)) return s;
    if (/^(顧客名なし|未定|不明|なし|[?？\s　]+)$/.test(s)) return s;
    return s + '様';
  };
  // 検索に打たれた言葉から、会社名の敬称（様・御中・さま）を落とす。言葉ごと（空白区切り）。
  window.ecsNoSama = function (q) {
    return String(q == null ? '' : q).replace(/(様|御中|さま|サマ)(?=[\s　]|$)/g, '').replace(/^[\s　]+|[\s　]+$/g, '');
  };
</script>
