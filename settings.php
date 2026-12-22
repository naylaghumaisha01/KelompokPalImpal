<?php
require_once __DIR__ . "/user_layout.php";
$u = require_user($conn);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) { flash("Permintaan tidak valid.", "err"); header("Location: settings.php"); exit; }
    $aksi = $_POST["aksi"] ?? "";

    if ($aksi === "notif") {
        $on = isset($_POST["notif"]) ? 1 : 0;
        $st = $conn->prepare("UPDATE users SET notif_enabled = ? WHERE id = ?");
        $st->bind_param("ii", $on, $u["id"]);
        $st->execute();
        if ($on) {
            $msg = "Notifikasi diaktifkan. Kami akan mengingatkan kamu mencatat konsumsi harian.";
            $n = $conn->prepare("INSERT INTO notification (userID, message) VALUES (?, ?)");
            $n->bind_param("is", $u["id"], $msg);
            $n->execute();
        }
        flash($on ? "Notifikasi diaktifkan." : "Notifikasi dimatikan.");
        header("Location: settings.php"); exit;
    }

    if ($aksi === "hapus_akun") {
        $st = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $st->bind_param("i", $u["id"]);
        $st->execute();
        $hash = $st->get_result()->fetch_column();
        if (!password_verify($_POST["password"] ?? "", (string)$hash)) {
            flash("Password salah, akun tidak dihapus.", "err");
            header("Location: settings.php"); exit;
        }
        $del = $conn->prepare("DELETE FROM users WHERE id = ?");   // riwayat ikut terhapus (CASCADE)
        $del->bind_param("i", $u["id"]);
        $del->execute();
        session_unset(); session_destroy();
        header("Location: index.html?msg=" . urlencode("Akun berhasil dihapus.") . "&type=ok");
        exit;
    }
}

ui_head("Settings"); ?>
<div class="hero">
  <a class="back" href="<?= e(home_url($u)) ?>" aria-label="Kembali">&larr;</a>
  <div class="badge"><?= ICON_GEAR ?></div>
</div>
<?php ui_flash(); ?>
<div class="wrap">
  <nav class="list" style="margin-top:34px">
    <form method="post" class="item" style="padding:0">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="aksi" value="notif">
      <label class="item" style="margin:0;width:100%;cursor:pointer;font-weight:600;color:#6B9A7F">
        Notification
        <span class="switch"><input type="checkbox" name="notif" <?= $u["notif_enabled"] ? "checked" : "" ?> onchange="this.form.submit()"><span></span></span>
      </label>
    </form>
    <a href="info.php?p=privacy">Privacy Policy</a>
    <a href="info.php?p=terms">Terms and Condition</a>
    <a href="#" id="shareBtn">Share with your Friends</a>
    <a href="info.php?p=about">About us</a>
    <a href="info.php?p=help">Help</a>
  </nav>
  <button type="button" class="btn-red" onclick="document.getElementById('dlgDel').showModal()">Delete Account</button>
</div>

<dialog id="dlgDel">
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="aksi" value="hapus_akun">
    <h3>Hapus akun?</h3>
    <p>Akun beserta riwayat konsumsi dan latihan akan dihapus permanen. Masukkan password untuk konfirmasi.</p>
    <input type="password" name="password" placeholder="Password" required>
    <div class="row" style="margin-top:14px">
      <div><button type="button" class="btn-green" style="margin:0;width:100%;min-width:0" onclick="this.closest('dialog').close()">Batal</button></div>
      <div><button type="submit" class="btn-red" style="margin:0;width:100%;min-width:0">Hapus</button></div>
    </div>
  </form>
</dialog>

<script>
  document.getElementById('shareBtn').addEventListener('click', async function(e){
    e.preventDefault();
    const url = location.origin + location.pathname.replace(/[^/]*$/, '') + 'index.html';
    const data = {title:'CaloriMate', text:'Coba CaloriMate, aplikasi pencatat kalori!', url};
    try {
      if (navigator.share) { await navigator.share(data); }
      else { await navigator.clipboard.writeText(url); alert('Tautan CaloriMate disalin:\n' + url); }
    } catch (err) {}
  });
</script>
<?php ui_nav(0, $u); ?>
<?php ui_foot();
