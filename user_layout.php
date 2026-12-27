<?php
// Layout & helper bersama untuk halaman User (profile, settings, history, dll.)
date_default_timezone_set("Asia/Jakarta");
session_start();
require_once __DIR__ . "/db.php";

// Hanya User yang boleh masuk
// Database lama belum punya kolom notif_enabled -> tambahkan otomatis
function ensure_schema(mysqli $conn): void {
    $r = $conn->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'notif_enabled'"
    );
    if ((int)$r->fetch_column() === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN notif_enabled TINYINT(1) NOT NULL DEFAULT 1");
    }
}

function require_user(mysqli $conn): array {
    ensure_schema($conn);
    if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "user") {
        header("Location: index.html?msg=" . urlencode("Silakan login sebagai User."));
        exit;
    }
    $stmt = $conn->prepare(
        "SELECT id, username, email, gender, age, height, weight, notif_enabled
         FROM users WHERE id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $_SESSION["id"]);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    if (!$u) {
        session_destroy();
        header("Location: index.html?msg=" . urlencode("Akun tidak ditemukan."));
        exit;
    }
    return $u;
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }

function csrf_token(): string {
    if (empty($_SESSION["csrf_user"])) $_SESSION["csrf_user"] = bin2hex(random_bytes(32));
    return $_SESSION["csrf_user"];
}
function csrf_ok(): bool {
    return hash_equals($_SESSION["csrf_user"] ?? "", $_POST["csrf_token"] ?? "");
}

function flash(string $msg, string $type = "ok"): void {
    $_SESSION["flash_user"] = [$msg, $type];
}
function take_flash(): ?array {
    $f = $_SESSION["flash_user"] ?? null;
    unset($_SESSION["flash_user"]);
    return $f;
}

function home_url(array $u): string {
    return "index.html?view=home&user=" . urlencode($u["username"]);
}

const ICON_PERSON = '<svg viewBox="0 0 100 70" width="84" height="60" fill="none" stroke="#2F6B4A" stroke-width="7"><circle cx="50" cy="20" r="14"/><path d="M12 68c0-22 17-31 38-31s38 9 38 31"/></svg>';
const ICON_GEAR = '<svg viewBox="0 0 24 24" width="72" height="72" fill="none" stroke="#2F6B4A" stroke-width="1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3h0a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5h0a1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8v0a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>';

function ui_head(string $title): void { ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | CaloriMate</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@1,600&display=swap" rel="stylesheet">
<style>
  :root{--cream:#F4EED5;--cream-dark:#E2DABC;--mint:#BFD8B8;--green:#3B8F62;--green-dark:#2F7A52;--text:#344B3B;--muted:#55665A;--red:#A62B2B}
  *{box-sizing:border-box;margin:0;padding:0}
  body{
    font-family:'Inter',Arial,sans-serif;
    background-color:#F4EED5;
    background-image:
      radial-gradient(ellipse 9px 17px at 28px 28px, transparent 62%, rgba(117,132,94,0.20) 66%, transparent 73%),
      radial-gradient(ellipse 8px 15px at 78px 75px, transparent 62%, rgba(117,132,94,0.16) 66%, transparent 73%),
      radial-gradient(ellipse 13px 8px at 105px 25px, transparent 62%, rgba(117,132,94,0.12) 66%, transparent 73%);
    background-size:120px 105px;
    background-attachment:fixed;
    color:var(--text);
    min-height:100vh;
  }
  .app{max-width:440px;margin:0 auto;min-height:100vh;position:relative;padding-bottom:40px}
  @media (min-width:600px){
    body{background-color:#E8E2C8}
    .app{
      background-color:#F4EED5;
      background-image:
        radial-gradient(ellipse 9px 17px at 28px 28px, transparent 62%, rgba(117,132,94,0.20) 66%, transparent 73%),
        radial-gradient(ellipse 8px 15px at 78px 75px, transparent 62%, rgba(117,132,94,0.16) 66%, transparent 73%),
        radial-gradient(ellipse 13px 8px at 105px 25px, transparent 62%, rgba(117,132,94,0.12) 66%, transparent 73%);
      background-size:120px 105px;
      box-shadow:0 10px 40px rgba(0,0,0,.12);
    }
  }
  a{color:inherit;text-decoration:none}

  /* header hijau bermotif garis kontur + tab krem berisi ikon */
  .hero{position:relative;height:190px;background:
      repeating-radial-gradient(circle at 80% 10%,transparent 0 16px,rgba(255,255,255,.35) 16px 17px),
      repeating-radial-gradient(circle at 10% 70%,transparent 0 22px,rgba(255,255,255,.25) 22px 23px),
      var(--mint)}
  .hero .back{position:absolute;left:18px;top:18px;font-size:22px;color:#2b4a39;line-height:1}
  .hero .badge{position:absolute;left:50%;bottom:0;transform:translateX(-50%);width:180px;height:112px;
      background-color:#F4EED5;border-radius:90px 90px 0 0;display:grid;place-items:center;padding-top:14px}
  .hero.logo-hero{height:150px;display:grid;place-items:center;text-align:center}
  .logo{font-family:'Playfair Display',serif;font-style:italic;color:var(--green);font-size:42px;line-height:1;text-shadow:1px 3px 3px rgba(0,0,0,.15)}
  .logo span{font-style:normal;font-weight:600}
  .tagline{font-family:'Playfair Display',serif;font-size:9px;color:var(--green);margin-top:6px}

  .wrap{padding:0 40px}
  .title{font-size:22px;font-weight:700;color:#2F6B4A;margin:26px 0 14px}
  .list a,.list .item{font-size:13px;display:flex;justify-content:space-between;align-items:center;padding:11px 0;font-weight:600;color:#2F6B4A;border:0;background:none;width:100%;font-family:inherit;cursor:pointer;text-align:left}
  .list a::after{content:"›";font-size:18px;color:#2F6B4A}
  .list a:hover{color:var(--green)}
  .btn-red{display:block;margin:34px auto 0;min-width:150px;padding:11px 28px;border-radius:20px;border:none;background:var(--red);color:#fff;font:600 12px 'Inter',sans-serif;cursor:pointer;box-shadow:0 4px 8px rgba(0,0,0,.2)}
  .btn-green{display:block;margin:22px auto 0;min-width:150px;padding:11px 28px;border-radius:20px;border:none;background:#3B8F62;color:#fff;font:600 12px 'Inter',sans-serif;cursor:pointer;box-shadow:0 4px 8px rgba(0,0,0,.2);text-align:center}
  .btn-green:hover{background:var(--green-dark)}

  .flash{margin:16px 40px 0;padding:10px 14px;border-radius:12px;font-size:12px}
  .flash.ok{background:#d1e7dd;color:#0f5132}.flash.err{background:#f8d7da;color:#842029}

  /* toggle notifikasi */
  .switch{position:relative;width:38px;height:20px;flex:none}
  .switch input{opacity:0;width:0;height:0}
  .switch span{position:absolute;inset:0;background:#c9d6cd;border-radius:20px;transition:.2s;cursor:pointer}
  .switch span::before{content:"";position:absolute;width:14px;height:14px;left:3px;top:3px;border-radius:50%;background:#fff;transition:.2s}
  .switch input:checked+span{background:var(--green)}
  .switch input:checked+span::before{transform:translateX(18px)}

  /* form */
  label{display:block;font-size:12px;font-weight:500;margin:14px 0 5px 6px}
  input,select{width:100%;height:42px;border:1px solid var(--green);border-radius:21px;background:rgba(255,255,255,.35);padding:0 18px;font:13px 'Inter',sans-serif;color:var(--text);outline:none}
  input:focus,select:focus{box-shadow:0 0 0 2px rgba(59,143,98,.25)}
  .row{display:flex;gap:12px}.row>div{flex:1}

  /* kartu hijau (History & Statistics) */
  .card{background:var(--mint);border-radius:26px;padding:18px 18px 20px;margin:14px 0;box-shadow:0 3px 8px rgba(0,0,0,.06)}
  .card select{height:36px;border-color:#8fb89a;background:rgba(255,255,255,.5);font-size:12px;font-weight:600}
  .card .date{font-size:11px;font-weight:600;margin:12px 4px 0}
  .stats{display:flex;gap:10px;margin-top:14px}
  .stat{flex:1;background:rgba(255,255,255,.5);border-radius:16px;padding:10px 8px;text-align:center}
  .stat b{display:block;font-size:17px}
  .stat small{font-size:9px;font-weight:500}
  .sub{font-size:12px;font-weight:700;margin:18px 4px 8px}
  .entry{display:flex;justify-content:space-between;gap:10px;padding:8px 4px;border-bottom:1px solid rgba(47,107,74,.15);font-size:12px}
  .entry:last-child{border-bottom:0}
  .entry small{display:block;font-size:10px;color:#4f7e63;font-weight:400}
  .entry .kcal{font-weight:700;white-space:nowrap}
  .bars{display:flex;align-items:flex-end;gap:4px;height:90px;padding:0 2px}
  .bars .grp{flex:1;display:flex;align-items:flex-end;gap:2px;height:100%}
  .bar{flex:1;background:var(--green);border-radius:5px 5px 0 0;min-height:2px;position:relative}
  .bar.burn{background:#D2842F}
  .legend{display:flex;gap:16px;justify-content:center;font-size:10px;margin-top:8px}
  .legend i{display:inline-block;width:9px;height:9px;border-radius:3px;background:var(--green);margin-right:5px}
  .legend i.burn{background:#D2842F}
  .trend{font-size:12px;padding:4px 4px}
  input.mini{height:36px;background:rgba(255,255,255,.5);border-color:#8fb89a;font-size:12px}
  .bar-lbl{display:flex;gap:4px;font-size:8px;margin-top:3px}.bar-lbl span{flex:1;text-align:center}
  .empty{font-size:12px;text-align:center;padding:14px 0;color:#4f7e63}
  dialog{border:none;border-radius:22px;padding:22px;max-width:340px;width:calc(100% - 32px);background:var(--cream);color:var(--text);margin:auto}
  dialog::backdrop{background:rgba(0,0,0,.4)}
  dialog h3{font-size:16px;margin-bottom:6px}dialog p{font-size:12px;margin-bottom:8px}
  .info p{font-size:13px;line-height:1.6;margin-bottom:12px}

  /* ===== DESKTOP: layout dua kolom (panel hijau kiri + konten kanan), seperti halaman login ===== */
  @media (min-width:900px){
    body{
      background-color:#F4EED5;
      background-image:
        radial-gradient(ellipse 9px 17px at 28px 28px, transparent 62%, rgba(117,132,94,0.20) 66%, transparent 73%),
        radial-gradient(ellipse 8px 15px at 78px 75px, transparent 62%, rgba(117,132,94,0.16) 66%, transparent 73%),
        radial-gradient(ellipse 13px 8px at 105px 25px, transparent 62%, rgba(117,132,94,0.12) 66%, transparent 73%);
      background-size:120px 105px;
      background-attachment:fixed;
    }
    .app{max-width:none;box-shadow:none;padding:0;background:none;display:grid;grid-template-columns:minmax(360px,40%) 1fr;grid-template-rows:auto 1fr}
    .hero,.hero.logo-hero{grid-column:1;grid-row:1 / span 3;position:sticky;top:0;height:100vh;
        border-radius:0 140px 140px 0 / 0 180px 180px 0;display:grid;place-items:center}
    .hero .back{left:32px;top:30px;font-size:30px}
    .hero .badge{position:static;transform:none;width:260px;height:260px;border-radius:50%;padding:0}
    .hero .badge svg{width:150px;height:auto}
    .hero.logo-hero .logo{font-size:84px}
    .hero.logo-hero .tagline{font-size:15px;margin-top:14px}
    .flash{grid-column:2;margin:28px 64px 0;max-width:640px;justify-self:center;width:calc(100% - 128px);font-size:14px}
    .wrap{grid-column:2;width:100%;max-width:760px;margin:0 auto;padding:48px 64px;align-self:center}
    .title{font-size:38px;margin:0 0 22px;color:#2F6B4A}
    .list a,.list .item,.list label.item{font-size:17px;padding:16px 0;border-bottom:1px solid rgba(47,107,74,.14);color:#2F6B4A}
    .list a::after{font-size:24px;color:#2F6B4A}
    .switch{width:48px;height:26px}.switch span::before{width:20px;height:20px;top:3px;left:3px}
    .switch input:checked+span::before{transform:translateX(22px)}
    .btn-red,.btn-green{font-size:15px;padding:14px 36px;min-width:200px;border-radius:26px}
    label{font-size:14px;margin:18px 0 6px 6px}
    input,select{height:48px;font-size:15px;border-radius:24px;padding:0 22px}
    .info p{font-size:16px}
    /* History & Statistics */
    .card{padding:26px 28px;border-radius:30px}
    .card select{height:44px;font-size:14px}
    .card .date{font-size:14px;margin-top:16px}
    .stat{padding:16px 10px;border-radius:20px}.stat b{font-size:28px}.stat small{font-size:12px}
    .sub{font-size:15px;margin:24px 4px 10px}
    .entry{font-size:15px;padding:11px 4px}.entry small{font-size:12px}
    .bars{height:130px}.bar-lbl{font-size:11px}.legend{font-size:12px}.trend{font-size:14px}input.mini{height:44px;font-size:14px}
    .empty{font-size:14px}
    dialog{max-width:420px;padding:28px}dialog h3{font-size:20px}dialog p{font-size:14px}
  }
  @media (min-width:1400px){ .wrap{max-width:860px} }
  /* ===== BOTTOM NAV (Settings | Home | Profile) dengan bulatan hijau tua yang berpindah ===== */
  .app{padding-bottom:110px}
  .bnav{position:fixed;left:50%;transform:translateX(-50%);bottom:24px;width:min(360px,calc(100% - 32px));height:50px;
      border-radius:25px;background:#2F6B4A;display:grid;grid-template-columns:repeat(3,1fr);
      box-shadow:0 4px 12px rgba(0,0,0,.2);z-index:50}
  .bnav a{position:relative;z-index:1;display:grid;place-items:center;height:50px}
  .bnav svg{width:22px;height:22px;stroke:#fff;fill:none;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
  .bnav .pill{position:absolute;top:5px;left:calc(100% / 3 * (var(--i, 1) + .5) - 20px);width:40px;height:40px;border-radius:50%;
      background:#477F5D;transition:left .35s cubic-bezier(.4,0,.2,1);z-index:0}
  /* ===== Halaman Program Latihan (user) ===== */
  .tabs{display:flex;gap:8px;margin:0 0 14px;flex-wrap:wrap}
  .tabs a{padding:7px 16px;border-radius:18px;font-size:12px;font-weight:600;background:rgba(255,255,255,.45);border:1px solid #8fb89a}
  .tabs a.on{background:var(--green);color:#fff;border-color:var(--green)}
  .pcard{background:var(--mint);border-radius:22px;padding:16px 18px;margin:0 0 12px;box-shadow:0 3px 8px rgba(0,0,0,.06)}
  .pcard h3{font-size:15px;margin-bottom:2px}
  .pcard .by{font-size:11px;color:#4f7e63;margin-bottom:8px}
  .pcard p{font-size:12px;line-height:1.5;margin-bottom:10px}
  .chips{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
  .chip{background:rgba(255,255,255,.55);border-radius:12px;padding:4px 10px;font-size:11px;font-weight:600}
  .pact{display:flex;gap:8px;flex-wrap:wrap}
  .btn-sm{border:none;border-radius:16px;padding:8px 18px;font:600 12px 'Inter',sans-serif;cursor:pointer;background:var(--green);color:#fff;display:inline-block;text-align:center}
  .btn-sm:hover{background:var(--green-dark)}
  .btn-sm.alt{background:rgba(255,255,255,.6);color:var(--text);border:1px solid #8fb89a}
  .btn-sm.danger{background:transparent;color:var(--red);border:1px solid var(--red)}
  .searchrow{display:flex;gap:8px;margin-bottom:14px}.searchrow select{max-width:44%}
  @media (min-width:900px){
    .pcard{padding:22px 26px;border-radius:26px}.pcard h3{font-size:19px}.pcard .by{font-size:13px}.pcard p{font-size:14px}
    .chip{font-size:13px;padding:5px 12px}.btn-sm{font-size:14px;padding:10px 24px}.tabs a{font-size:14px;padding:9px 20px}
  }
</style>
</head>
<body>
<div class="app">
<?php }

function ui_flash(): void {
    if ($f = take_flash()) echo '<div class="flash ' . e($f[1]) . '">' . e($f[0]) . '</div>';
}

function ui_nav(int $active, array $u): void {
    $items = [
        ["settings.php", "Settings", '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3h0a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5h0a1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8v0a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'],
        [home_url($u), "Home", '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>'],
        ["profile.php", "Profile", '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-5 15-5 16 0"/>'],
    ];
    echo '<nav class="bnav" id="bnav" data-active="' . $active . '"><span class="pill" id="pill"></span>';
    foreach ($items as $i => [$href, $label, $svg]) {
        echo '<a href="' . e($href) . '" data-i="' . $i . '" aria-label="' . $label . '" title="' . $label . '"'
           . ($i === $active ? ' aria-current="page"' : '') . '><svg viewBox="0 0 24 24">' . $svg . '</svg></a>';
    }
    echo '</nav>';
    ?>
<script>
(function(){
  var nav = document.getElementById('bnav'), pill = document.getElementById('pill');
  var cur = +nav.dataset.active, from = cur;
  try { var p = sessionStorage.getItem('navPrev'); if (p !== null && p !== '') from = +p; sessionStorage.setItem('navPrev', cur); } catch(e) {}
  pill.style.setProperty('--i', from);
  requestAnimationFrame(function(){ requestAnimationFrame(function(){ pill.style.setProperty('--i', cur); }); });
  nav.querySelectorAll('a').forEach(function(a){
    a.addEventListener('click', function(e){
      var i = +a.dataset.i;
      if (i === cur) { e.preventDefault(); window.scrollTo({top:0, behavior:'smooth'}); return; }
      e.preventDefault();
      pill.style.setProperty('--i', i);
      try { sessionStorage.setItem('navPrev', i); } catch(err) {}
      setTimeout(function(){ location.href = a.href; }, 280);
    });
  });
})();
</script>
<?php
}

function ui_foot(): void { echo "</div>\n</body>\n</html>"; }