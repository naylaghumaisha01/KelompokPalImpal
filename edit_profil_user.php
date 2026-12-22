<?php
require_once __DIR__ . "/user_layout.php";
$u = require_user($conn);
$err = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $email    = trim($_POST["email"] ?? "");
    $gender   = $_POST["gender"] ?? "";
    $age      = (int)($_POST["age"] ?? 0);
    $height   = (float)($_POST["height"] ?? 0);
    $weight   = (float)($_POST["weight"] ?? 0);

    if (!csrf_ok()) {
        $err = "Permintaan tidak valid.";
    } elseif ($username === "" || $email === "" || !in_array($gender, ["Male", "Female"]) || $age <= 0 || $age > 120 || $height <= 0 || $weight <= 0) {
        $err = "Data belum lengkap atau tidak valid.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = "Format email salah.";
    } else {
        $cek = $conn->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id <> ?");
        $cek->bind_param("ssi", $username, $email, $u["id"]);
        $cek->execute();
        if ($cek->get_result()->num_rows > 0) {
            $err = "Username atau email sudah dipakai akun lain.";
        } else {
            $st = $conn->prepare("UPDATE users SET username=?, email=?, gender=?, age=?, height=?, weight=? WHERE id=?");
            $st->bind_param("sssiddi", $username, $email, $gender, $age, $height, $weight, $u["id"]);
            $st->execute();
            $_SESSION["name"] = $username;
            flash("Profil berhasil diperbarui.");
            header("Location: profile.php"); exit;
        }
    }
    $u = array_merge($u, compact("username", "email", "gender", "age", "height", "weight"));
}

ui_head("Edit Profile"); ?>
<div class="hero">
  <a class="back" href="profile.php" aria-label="Kembali">&larr;</a>
  <div class="badge"><?= ICON_PERSON ?></div>
</div>
<div class="wrap">
  <h1 class="title">Edit Profile</h1>
  <?php if ($err): ?><div class="flash err" style="margin:0 0 8px"><?= e($err) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <label>Username</label><input type="text" name="username" value="<?= e($u["username"]) ?>" required>
    <label>Email</label><input type="email" name="email" value="<?= e($u["email"]) ?>" required>
    <div class="row">
      <div><label>Gender</label>
        <select name="gender">
          <option value="Male" <?= $u["gender"] === "Male" ? "selected" : "" ?>>Male</option>
          <option value="Female" <?= $u["gender"] === "Female" ? "selected" : "" ?>>Female</option>
        </select></div>
      <div><label>Age</label><input type="number" name="age" min="1" max="120" value="<?= e($u["age"]) ?>" required></div>
    </div>
    <div class="row">
      <div><label>Height (cm)</label><input type="number" name="height" step="0.1" value="<?= e($u["height"]) ?>" required></div>
      <div><label>Weight (kg)</label><input type="number" name="weight" step="0.1" value="<?= e($u["weight"]) ?>" required></div>
    </div>
    <button type="submit" class="btn-green">Save</button>
  </form>
</div>
<?php ui_nav(2, $u); ?>
<?php ui_foot();
