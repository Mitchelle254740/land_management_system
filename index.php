<?php
require 'config.php';

$types = ['Building permit', 'Change of land use', 'Land subdivision', 'Land amalgamation', 'Occupation certificate'];
$me = isset($_SESSION['uid']) ? q('SELECT * FROM users WHERE id=?', [$_SESSION['uid']])->fetch_assoc() : null;
$officer = $me && $me['role'] === 'officer';
$page = $_GET['page'] ?? 'home';

/* ---------- Open an attached document (owner or officer only) ---------- */
if ($page === 'document' && $me) {
    $r = q('SELECT user_id, document FROM applications WHERE id=?', [(int)($_GET['id'] ?? 0)])->fetch_assoc();
    $file = $r && $r['document'] ? __DIR__ . '/uploads/' . $r['document'] : '';
    if (!$file || !is_file($file) || (!$officer && $r['user_id'] != $me['id'])) die('Document not found.');
    header('Content-Type: ' . mime_content_type($file));
    header('Content-Disposition: inline; filename="' . $r['document'] . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

/* ---------- Form actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) die('Session expired. Go back and reload the page.');
    $p = array_map('trim', $_POST);
    $act = $p['action'] ?? '';

    if ($act === 'register') {
        if ($p['name'] === '' || !filter_var($p['email'], FILTER_VALIDATE_EMAIL) || strlen($p['password']) < 8)
            go('register', 'Enter your name, a valid email and a password of at least 8 characters.');
        if (q('SELECT id FROM users WHERE email=?', [$p['email']])->num_rows)
            go('register', 'That email already has an account. Log in instead.');
        // The very first account becomes the planning officer.
        $role = q('SELECT id FROM users LIMIT 1')->num_rows ? 'applicant' : 'officer';
        q('INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)',
          [$p['name'], $p['email'], password_hash($p['password'], PASSWORD_DEFAULT), $role]);
        go('home', 'Account created. You can now log in.');
    }
    if ($act === 'login') {
        $u = q('SELECT * FROM users WHERE email=?', [$p['email']])->fetch_assoc();
        if (!$u || !password_verify($p['password'], $u['password'])) go('home', 'Wrong email or password.');
        session_regenerate_id(true);
        $_SESSION['uid'] = $u['id'];
        go();
    }
    if ($act === 'logout') { session_destroy(); header('Location: index.php'); exit; }

    if ($act === 'apply' && $me && !$officer) {
        if (!in_array($p['type'], $types) || $p['parcel'] === '' || $p['location'] === '' || $p['details'] === '')
            go('apply', 'Fill in every field.');
        $f = $_FILES['document'] ?? null;
        $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024)
            go('apply', 'Attach a document of 5 MB or less.');
        $mime = mime_content_type($f['tmp_name']);
        if (!isset($allowed[$mime])) go('apply', 'The document must be a PDF, JPG or PNG file.');

        $dir = __DIR__ . '/uploads';
        if (!is_dir($dir)) mkdir($dir);
        // Block direct browser access; files are opened through index.php only.
        if (!is_file("$dir/.htaccess")) file_put_contents("$dir/.htaccess", "Require all denied");
        $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) go('apply', 'The document could not be saved. Try again.');

        q('INSERT INTO applications (user_id,type,parcel_no,location,details,document) VALUES (?,?,?,?,?,?)',
          [$me['id'], $p['type'], $p['parcel'], $p['location'], $p['details'], $name]);
        go('home', 'Application submitted.');
    }
    if ($act === 'decide' && $officer && in_array($p['status'], ['Approved', 'Rejected'])) {
        $id = (int)$p['id'];
        if ($p['status'] === 'Rejected' && $p['remarks'] === '') go('home', 'Give a reason when rejecting.');
        $licence = $p['status'] === 'Approved' ? sprintf('LUP/%s/%05d', date('Y'), $id) : null;
        q("UPDATE applications SET status=?, remarks=?, licence_no=?, decided_at=NOW() WHERE id=? AND status='Pending'",
          [$p['status'], $p['remarks'], $licence, $id]);
        go('home', 'Decision saved.');
    }
    go();
}
$msg = $_SESSION['msg'] ?? '';
unset($_SESSION['msg']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Land and Urban Planning Licensing System</title>
<style>
body{margin:0;font:16px/1.5 "Segoe UI",Arial,sans-serif;background:#eef2ee;color:#16291f}
header{background:#14503a;color:#fff;padding:14px 5%;border-bottom:6px solid #d9a520;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
header a{color:#fff;margin-right:16px}
main{max-width:860px;margin:24px auto;padding:0 16px}
.box{background:#fff;border:1px solid #c9d5cc;border-radius:6px;padding:18px;margin-bottom:16px}
input,select,textarea{width:100%;box-sizing:border-box;padding:9px;margin:4px 0 12px;border:1px solid #9db0a3;border-radius:4px;font:inherit}
button{background:#14503a;color:#fff;border:0;border-radius:4px;padding:9px 16px;font:inherit;cursor:pointer}
button.no{background:#9b2c2c}
.msg{background:#fff4cc;padding:10px 14px;border-radius:4px}
.Approved{color:#14703f}.Rejected{color:#9b2c2c}.Pending{color:#8a6100}
.cert{border:4px double #14503a;text-align:center;padding:36px}
@media print{header,.noprint{display:none}body{background:#fff}}
</style>
</head>
<body>
<header>
  <strong>Nairobi Land and Urban Planning Licensing</strong>
  <nav>
    <a href="index.php">Home</a><a href="index.php?page=verify">Verify a licence</a>
    <?php if ($me && !$officer): ?><a href="index.php?page=apply">New application</a><?php endif; ?>
    <?php if ($me): ?><form method="post" style="display:inline"><?= token() ?><button name="action" value="logout">Log out</button></form><?php endif; ?>
  </nav>
</header>
<main>
<?php if ($msg): ?><p class="msg"><?= e($msg) ?></p><?php endif; ?>

<?php if ($page === 'verify'):
    $no = trim($_GET['no'] ?? ''); ?>
    <div class="box"><h2>Verify a licence</h2>
    <form><input type="hidden" name="page" value="verify">
    <label>Licence number<input name="no" value="<?= e($no) ?>" placeholder="LUP/2026/00001" required></label>
    <button>Check licence</button></form>
    <?php if ($no):
        $r = q('SELECT type,parcel_no,location FROM applications WHERE licence_no=?', [$no])->fetch_assoc();
        echo $r ? '<p class="Approved">Valid: ' . e($r['type']) . ' for parcel ' . e($r['parcel_no']) . ', ' . e($r['location']) . '.</p>'
                : '<p class="Rejected">No licence has that number.</p>';
    endif; ?></div>

<?php elseif (!$me && $page === 'register'): ?>
    <form method="post" class="box"><h2>Create an account</h2><?= token() ?>
    <label>Full name<input name="name" required maxlength="100"></label>
    <label>Email<input type="email" name="email" required></label>
    <label>Password (8 or more characters)<input type="password" name="password" required minlength="8"></label>
    <button name="action" value="register">Create account</button></form>

<?php elseif (!$me): ?>
    <form method="post" class="box"><h2>Log in</h2><?= token() ?>
    <label>Email<input type="email" name="email" required></label>
    <label>Password<input type="password" name="password" required></label>
    <button name="action" value="login">Log in</button>
    <p>New here? <a href="index.php?page=register">Create an account</a></p></form>

<?php elseif ($page === 'apply' && !$officer): ?>
    <form method="post" class="box" enctype="multipart/form-data"><h2>New application</h2><?= token() ?>
    <label>Licence type<select name="type"><?php foreach ($types as $t) echo '<option>' . e($t) . '</option>'; ?></select></label>
    <label>Land parcel (LR) number<input name="parcel" required maxlength="60"></label>
    <label>Location (sub-county and ward)<input name="location" required maxlength="150"></label>
    <label>Description of the proposed development<textarea name="details" rows="4" required></textarea></label>
    <label>Supporting document, such as a title deed or building plan (PDF, JPG or PNG, up to 5 MB)
    <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" required></label>
    <button name="action" value="apply">Submit application</button></form>

<?php elseif ($page === 'licence'):
    $r = q("SELECT a.*, u.name FROM applications a JOIN users u ON u.id=a.user_id WHERE a.id=? AND a.status='Approved'",
           [(int)($_GET['id'] ?? 0)])->fetch_assoc();
    if ($r && ($officer || $r['user_id'] == $me['id'])): ?>
    <div class="box cert"><h1><?= e($r['type']) ?></h1>
    <p>Licence number <strong><?= e($r['licence_no']) ?></strong></p>
    <p>Issued to <strong><?= e($r['name']) ?></strong> for parcel <?= e($r['parcel_no']) ?>, <?= e($r['location']) ?>.</p>
    <p>Date of approval: <?= e(date('j F Y', strtotime($r['decided_at']))) ?></p></div>
    <button class="noprint" onclick="window.print()">Print licence</button>
    <?php else: ?><p class="msg">Licence not found.</p><?php endif; ?>

<?php else:
    $sql = 'SELECT a.*, u.name FROM applications a JOIN users u ON u.id=a.user_id';
    $rows = ($officer ? q("$sql ORDER BY a.id DESC") : q("$sql WHERE a.user_id=? ORDER BY a.id DESC", [$me['id']]))->fetch_all(MYSQLI_ASSOC);
    $count = array_count_values(array_column($rows, 'status')); ?>
    <h2><?= $officer ? 'Officer dashboard' : 'My applications' ?></h2>
    <p class="box">Pending: <?= $count['Pending'] ?? 0 ?> &nbsp; Approved: <?= $count['Approved'] ?? 0 ?> &nbsp; Rejected: <?= $count['Rejected'] ?? 0 ?></p>
    <?php if (!$rows): ?><p><?= $officer ? 'No applications yet.' : 'No applications yet. Choose “New application” to start.' ?></p><?php endif; ?>
    <?php foreach ($rows as $r): ?>
    <div class="box">
        <strong><?= e($r['type']) ?></strong> <span class="<?= e($r['status']) ?>"><?= e($r['status']) ?></span>
        <div>Parcel <?= e($r['parcel_no']) ?>, <?= e($r['location']) ?>. Applicant: <?= e($r['name']) ?></div>
        <p><?= nl2br(e($r['details'])) ?></p>
        <?php if ($r['document']): ?><p><a href="index.php?page=document&id=<?= (int)$r['id'] ?>" target="_blank">View attached document</a></p><?php endif; ?>
        <?php if ($r['remarks']): ?><p>Officer’s remarks: <?= e($r['remarks']) ?></p><?php endif; ?>
        <?php if ($r['status'] === 'Approved'): ?><a href="index.php?page=licence&id=<?= (int)$r['id'] ?>">View licence</a><?php endif; ?>
        <?php if ($officer && $r['status'] === 'Pending'): ?>
        <form method="post"><?= token() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <input name="remarks" maxlength="255" placeholder="Remarks (required to reject)">
        <button name="status" value="Approved">Approve</button> <button class="no" name="status" value="Rejected">Reject</button></form>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
</main>
</body>
</html>