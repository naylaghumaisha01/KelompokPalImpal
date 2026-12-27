<?php
require_once __DIR__ . "/user_layout.php";
$u = require_user($conn);

ui_head("Profile"); ?>
<div class="hero">
  <a class="back" href="<?= e(home_url($u)) ?>" aria-label="Kembali">&larr;</a>
  <div class="badge"><?= ICON_PERSON ?></div>
</div>
<?php ui_flash(); ?>
<div class="wrap">
  <h1 class="title"><?= e($u["username"]) ?></h1>
  <nav class="list">
    <a href="edit_profil_user.php">Edit Profile</a>
    <a href="program_saya.php">Program Latihan</a>
    <a href="history.php">History and Statistics</a>
    <a href="download_data.php">Download Data</a>
    <a href="info.php?p=language">Language</a>
    <a href="info.php?p=help">Help</a>
  </nav>
  <a class="btn-red" href="logout.php" onclick="return confirm('Log out dari CaloriMate?')" style="text-align:center">Log Out</a>
</div>
<?php ui_nav(2, $u); ?>
<?php ui_foot();
