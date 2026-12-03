<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/file_storage.php';

$user = require_login();
$active = 'profile';
$pageTitle = 'Edit Profile';
$pageSubtitle = 'Keep your info up to date.';
$errors = [];
$yearLevels = ['Grade 11', 'Grade 12', '1st Year', '2nd Year', '3rd Year', '4th Year', '5th Year'];

$old = [
    'first_name' => trim($_POST['first_name'] ?? $user['first_name']),
    'last_name' => trim($_POST['last_name'] ?? $user['last_name']),
    'school' => trim($_POST['school'] ?? $user['school']),
    'course_strand' => trim($_POST['course_strand'] ?? $user['course_strand']),
    'year_level' => trim($_POST['year_level'] ?? $user['year_level']),
    'location' => trim($_POST['location'] ?? ($user['location'] ?? '')),
    'bio' => trim($_POST['bio'] ?? ($user['bio'] ?? '')),
    'is_discoverable' => isset($_POST['is_discoverable']) ? 1 : ($_SERVER['REQUEST_METHOD'] === 'POST' ? 0 : (int) ($user['is_discoverable'] ?? 1)),
    'show_online_status' => isset($_POST['show_online_status']) ? 1 : ($_SERVER['REQUEST_METHOD'] === 'POST' ? 0 : (int) ($user['show_online_status'] ?? 1)),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (['first_name', 'last_name', 'school', 'course_strand', 'year_level'] as $field) {
        if ($old[$field] === '') {
            $errors[] = 'Please complete all required fields.';
            break;
        }
    }

    $avatarPath = null;
    if (!$errors && isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The profile photo could not be uploaded.';
        } elseif ($_FILES['avatar']['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Profile photo must be 2MB or smaller.';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $_FILES['avatar']['tmp_name']);
            finfo_close($finfo);

            $extensions = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
            ];

            if (!isset($extensions[$mime])) {
                $errors[] = 'Profile photo must be a PNG or JPG image.';
            } elseif (@getimagesize($_FILES['avatar']['tmp_name']) === false) {
                $errors[] = 'The uploaded file is not a valid image.';
            } else {
                try {
                    $storedAvatar = store_uploaded_file($_FILES['avatar'], (int) $user['id'], 'avatar', $extensions, 2 * 1024 * 1024);
                    $avatarPath = $storedAvatar['path'];
                } catch (RuntimeException $uploadError) {
                    $errors[] = $uploadError->getMessage();
                }
            }
        }
    }

    if (!$errors) {
        $stmt = db()->prepare('
            UPDATE users
            SET first_name = ?, last_name = ?, school = ?, course_strand = ?, year_level = ?, location = ?, bio = ?, is_discoverable = ?, show_online_status = ?, last_seen_at = IF(? = 1, last_seen_at, NULL), avatar_path = COALESCE(?, avatar_path)
            WHERE id = ?
        ');
        $stmt->execute([
            $old['first_name'],
            $old['last_name'],
            $old['school'],
            $old['course_strand'],
            $old['year_level'],
            clean_text($old['location'], 160),
            $old['bio'],
            $old['is_discoverable'],
            $old['show_online_status'],
            $old['show_online_status'],
            $avatarPath,
            (int) $user['id'],
        ]);

        if ($avatarPath && !empty($user['avatar_path']) && $user['avatar_path'] !== $avatarPath) {
            delete_stored_file($user['avatar_path']);
        }

        unset($_SESSION['presence_updated_at']);
        set_flash('success', 'Profile and privacy settings updated.');
        redirect('profile.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Profile - StudyBuddy Finder</title>
<link rel="stylesheet" href="assets/css/tailwind.css?v=20261203a">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=20261203b">
</head>
<body class="bg-[var(--paper)]">
<div class="flex">
  <?php include 'includes/sidebar.php'; ?>

  <main class="flex-1 px-8 py-8 max-w-[900px]">
    <?php include 'includes/topbar.php'; ?>

    <?php if ($errors): ?>
      <div class="mb-5 rounded-xl border px-4 py-3 text-sm font-semibold" style="background:#FFEAE6; color:var(--coral); border-color:#FFDAD3">
        <?= e($errors[0]) ?>
      </div>
    <?php endif; ?>

    <form action="edit_profile.php" method="POST" enctype="multipart/form-data" class="card p-8 flex flex-col gap-7">
      <?= csrf_field() ?>

      <div class="flex items-center gap-5">
        <?= avatar_html($user, 'w-20 h-20 text-2xl') ?>
        <div>
          <label for="avatar" class="btn-ghost bg-white text-sm inline-block cursor-pointer">Change photo</label>
          <input type="file" id="avatar" name="avatar" accept="image/png,image/jpeg" class="hidden">
          <p class="text-xs text-[var(--muted)] mt-2">PNG or JPG, up to 2MB.</p>
        </div>
      </div>

      <div class="grid md:grid-cols-2 gap-5">
        <div class="field">
          <label for="first_name">First name</label>
          <input type="text" id="first_name" name="first_name" value="<?= e($old['first_name']) ?>" required>
        </div>
        <div class="field">
          <label for="last_name">Last name</label>
          <input type="text" id="last_name" name="last_name" value="<?= e($old['last_name']) ?>" required>
        </div>
        <div class="field">
          <label for="school">School</label>
          <input type="text" id="school" name="school" value="<?= e($old['school']) ?>" required>
        </div>
        <div class="field">
          <label for="course_strand">Course / Strand</label>
          <input type="text" id="course_strand" name="course_strand" value="<?= e($old['course_strand']) ?>" required>
        </div>
        <div class="field">
          <label for="year_level">Year / Grade level</label>
          <select id="year_level" name="year_level" required>
            <?php foreach ($yearLevels as $year): ?>
              <option <?= selected_attr($old['year_level'], $year) ?>><?= e($year) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="location">City / Campus area</label>
          <input type="text" id="location" name="location" maxlength="160" value="<?= e($old['location']) ?>" placeholder="e.g. Diliman, Quezon City">
          <p class="text-xs text-[var(--muted)] mt-2">Use a general area, not your street address.</p>
        </div>
        <div class="field md:col-span-2">
          <label for="bio">Bio</label>
          <textarea id="bio" name="bio"><?= e($old['bio']) ?></textarea>
        </div>
      </div>

      <label class="flex items-start gap-2.5 text-sm text-[var(--muted)]">
        <input type="checkbox" name="is_discoverable" value="1" class="mt-0.5 rounded accent-[var(--lime-deep)]" <?= checked_attr((bool) $old['is_discoverable']) ?>>
        Let verified users find me in Buddy Discovery using my school, course, and general location.
      </label>

      <label class="flex items-start gap-2.5 text-sm text-[var(--muted)]">
        <input type="checkbox" name="show_online_status" value="1" class="mt-0.5 rounded accent-[var(--lime-deep)]" <?= checked_attr((bool) $old['show_online_status']) ?>>
        Show my online status to other users while StudyBuddy is open. Turn this off to keep my activity private.
      </label>

      <div class="flex items-center gap-3 pt-2">
        <button type="submit" class="btn-primary">Save Changes</button>
        <a href="profile.php" class="btn-ghost bg-white">Cancel</a>
      </div>
    </form>
  </main>
</div>
</body>
</html>
