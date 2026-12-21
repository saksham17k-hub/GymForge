<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$admin = gf_require_role(['admin']);
$pdo = gf_db();

$muscleGroups = $pdo->query('SELECT * FROM muscle_groups ORDER BY name ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gf_require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save_exercise') {
            $id         = (int) ($_POST['id'] ?? 0);
            $name       = trim((string) ($_POST['name'] ?? ''));
            $category   = in_array($_POST['category'] ?? '', EXERCISE_CATEGORIES, true) ? $_POST['category'] : 'Chest';
            $primaryTxt = trim((string) ($_POST['primary_muscle'] ?? ''));
            $secondTxt  = trim((string) ($_POST['secondary_muscles'] ?? ''));
            $equipment  = trim((string) ($_POST['equipment'] ?? 'Dumbbells'));
            $difficulty = in_array($_POST['difficulty'] ?? '', DIFFICULTY_LEVELS, true) ? $_POST['difficulty'] : 'Intermediate';
            $desc       = trim((string) ($_POST['description'] ?? ''));
            $startPos   = trim((string) ($_POST['starting_position'] ?? ''));
            $instruct   = trim((string) ($_POST['instructions'] ?? ''));
            $breathing  = trim((string) ($_POST['breathing_tips'] ?? 'Exhale on exertion, inhale on eccentric.'));
            $mistakes   = trim((string) ($_POST['common_mistakes'] ?? 'Using momentum instead of controlled form.'));
            $precautions = trim((string) ($_POST['precautions'] ?? 'Stop immediately if joint pain occurs.'));
            $sets       = max(1, min(12, (int) ($_POST['recommended_sets'] ?? 3)));
            $reps       = trim((string) ($_POST['recommended_reps'] ?? '10-12'));
            $rest       = max(0, min(600, (int) ($_POST['rest_seconds'] ?? 60)));
            $pMuscleIds = array_map('intval', $_POST['primary_muscle_ids'] ?? []);
            $sMuscleIds = array_map('intval', $_POST['secondary_muscle_ids'] ?? []);

            if ($name === '' || $primaryTxt === '' || $desc === '') {
                throw new RuntimeException('Name, primary muscle, and description are required.');
            }

            $uploadedPath = gf_handle_exercise_upload('image_file');
            $imagePath = $uploadedPath ?: trim((string) ($_POST['existing_image'] ?? ''));
            if ($imagePath === '') {
                $imagePath = gf_category_svg($category);
            }

            $pdo->beginTransaction();
            if ($id > 0) {
                $pdo->prepare(
                    'UPDATE exercises SET name=?, category=?, primary_muscle=?, secondary_muscles=?, equipment=?, difficulty=?,
                      description=?, starting_position=?, instructions=?, breathing_tips=?, common_mistakes=?, precautions=?,
                      image_url=?, recommended_sets=?, recommended_reps=?, rest_seconds=?
                     WHERE id=?'
                )->execute([$name, $category, $primaryTxt, $secondTxt, $equipment, $difficulty, $desc, $startPos, $instruct, $breathing, $mistakes, $precautions, $imagePath, $sets, $reps, $rest, $id]);
                $exId = $id;
            } else {
                $slug = gf_slugify($name);
                $pdo->prepare(
                    'INSERT INTO exercises (name, slug, category, primary_muscle, secondary_muscles, equipment, difficulty,
                      description, starting_position, instructions, breathing_tips, common_mistakes, precautions,
                      image_url, recommended_sets, recommended_reps, rest_seconds, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([$name, $slug, $category, $primaryTxt, $secondTxt, $equipment, $difficulty, $desc, $startPos, $instruct, $breathing, $mistakes, $precautions, $imagePath, $sets, $reps, $rest, (int) $admin['id']]);
                $exId = (int) $pdo->lastInsertId();
            }

            // Refresh muscle map links
            $pdo->prepare('DELETE FROM exercise_muscles WHERE exercise_id = ?')->execute([$exId]);
            $insM = $pdo->prepare('INSERT IGNORE INTO exercise_muscles (exercise_id, muscle_group_id, role) VALUES (?, ?, ?)');
            foreach ($pMuscleIds as $mid) {
                if ($mid > 0) $insM->execute([$exId, $mid, 'primary']);
            }
            foreach ($sMuscleIds as $mid) {
                if ($mid > 0 && !in_array($mid, $pMuscleIds, true)) $insM->execute([$exId, $mid, 'secondary']);
            }

            $pdo->commit();
            gf_flash('success', $id > 0 ? 'Exercise updated.' : 'Exercise created.');
        } elseif ($action === 'delete_exercise') {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM exercises WHERE id = ?')->execute([$id]);
            gf_flash('success', 'Exercise deleted.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        gf_flash('error', $e->getMessage());
    }
    gf_redirect(url('admin/exercises.php'));
}

$editEx = null;
$editPrimaryIds = [];
$editSecondaryIds = [];
if (!empty($_GET['edit'])) {
    $eStmt = $pdo->prepare('SELECT * FROM exercises WHERE id = ? LIMIT 1');
    $eStmt->execute([(int) $_GET['edit']]);
    $editEx = $eStmt->fetch() ?: null;
    if ($editEx) {
        $mStmt = $pdo->prepare('SELECT muscle_group_id, role FROM exercise_muscles WHERE exercise_id = ?');
        $mStmt->execute([(int) $editEx['id']]);
        foreach ($mStmt->fetchAll() as $mr) {
            if ($mr['role'] === 'primary') $editPrimaryIds[] = (int) $mr['muscle_group_id'];
            else $editSecondaryIds[] = (int) $mr['muscle_group_id'];
        }
    }
}

$exercises = $pdo->query('SELECT id, name, category, primary_muscle, equipment, difficulty, recommended_sets, recommended_reps, image_url FROM exercises ORDER BY category, name')->fetchAll();

$pageTitle = 'Manage Exercise Library';
$pageSubtitle = 'Create, edit, upload demo GIFs/images, map muscles, and delete exercises';
$activeNav = 'admin-exercises';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="gf-card mb-4">
  <div class="gf-card-head">
    <h2 class="gf-card-title"><i class="fa-solid <?= $editEx ? 'fa-pen' : 'fa-plus-circle' ?>"></i> <?= $editEx ? 'Edit Exercise: ' . e($editEx['name']) : 'Add New Exercise' ?></h2>
    <?php if ($editEx): ?>
      <a href="<?= e(url('admin/exercises.php')) ?>" class="btn-gf-outline btn-gf-sm">Cancel Edit</a>
    <?php endif; ?>
  </div>
  <form method="post" enctype="multipart/form-data" class="row g-3">
    <?= gf_csrf_field() ?>
    <input type="hidden" name="action" value="save_exercise">
    <input type="hidden" name="id" value="<?= (int) ($editEx['id'] ?? 0) ?>">
    <input type="hidden" name="existing_image" value="<?= e($editEx['image_url'] ?? '') ?>">

    <div class="col-md-4"><label class="gf-label">Exercise Name</label><input type="text" name="name" class="gf-input" required value="<?= e($editEx['name'] ?? '') ?>"></div>
    <div class="col-md-3">
      <label class="gf-label">Category</label>
      <select name="category" class="gf-select">
        <?php foreach (EXERCISE_CATEGORIES as $cat): ?>
          <option value="<?= e($cat) ?>" <?= ($editEx['category'] ?? '') === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3"><label class="gf-label">Equipment</label><input type="text" name="equipment" class="gf-input" required value="<?= e($editEx['equipment'] ?? 'Dumbbells') ?>"></div>
    <div class="col-md-2">
      <label class="gf-label">Difficulty</label>
      <select name="difficulty" class="gf-select">
        <?php foreach (DIFFICULTY_LEVELS as $lvl): ?>
          <option value="<?= e($lvl) ?>" <?= ($editEx['difficulty'] ?? 'Intermediate') === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4"><label class="gf-label">Primary Muscle Label</label><input type="text" name="primary_muscle" class="gf-input" required value="<?= e($editEx['primary_muscle'] ?? '') ?>" placeholder="e.g. Pectoralis Major"></div>
    <div class="col-md-4"><label class="gf-label">Secondary Muscles Label</label><input type="text" name="secondary_muscles" class="gf-input" value="<?= e($editEx['secondary_muscles'] ?? '') ?>" placeholder="e.g. Triceps, Anterior Deltoids"></div>
    <div class="col-md-4"><label class="gf-label">Demo Image / GIF Upload (Max 4MB)</label><input type="file" name="image_file" class="gf-input" accept="image/jpeg,image/png,image/webp,image/gif"></div>

    <div class="col-md-2"><label class="gf-label">Sets</label><input type="number" name="recommended_sets" min="1" max="12" class="gf-input" value="<?= (int) ($editEx['recommended_sets'] ?? 3) ?>"></div>
    <div class="col-md-2"><label class="gf-label">Reps</label><input type="text" name="recommended_reps" class="gf-input" value="<?= e($editEx['recommended_reps'] ?? '10-12') ?>"></div>
    <div class="col-md-2"><label class="gf-label">Rest (sec)</label><input type="number" name="rest_seconds" min="0" max="600" class="gf-input" value="<?= (int) ($editEx['rest_seconds'] ?? 60) ?>"></div>
    <div class="col-md-6"><label class="gf-label">Description</label><input type="text" name="description" class="gf-input" required value="<?= e($editEx['description'] ?? '') ?>"></div>

    <div class="col-md-6"><label class="gf-label">Starting Position</label><textarea name="starting_position" rows="2" class="gf-textarea"><?= e($editEx['starting_position'] ?? '') ?></textarea></div>
    <div class="col-md-6"><label class="gf-label">Step-by-Step Instructions (one per line)</label><textarea name="instructions" rows="2" class="gf-textarea"><?= e($editEx['instructions'] ?? '') ?></textarea></div>

    <div class="col-md-4"><label class="gf-label">Breathing Tips</label><input type="text" name="breathing_tips" class="gf-input" value="<?= e($editEx['breathing_tips'] ?? 'Inhale on eccentric, exhale on exertion.') ?>"></div>
    <div class="col-md-4"><label class="gf-label">Common Mistakes</label><input type="text" name="common_mistakes" class="gf-input" value="<?= e($editEx['common_mistakes'] ?? 'Using momentum, rushing reps.') ?>"></div>
    <div class="col-md-4"><label class="gf-label">Safety Precautions</label><input type="text" name="precautions" class="gf-input" value="<?= e($editEx['precautions'] ?? 'Stop immediately if pain occurs.') ?>"></div>

    <div class="col-md-6">
      <label class="gf-label">SVG Primary Muscles (Orange)</label>
      <select name="primary_muscle_ids[]" multiple class="gf-select" size="4">
        <?php foreach ($muscleGroups as $mg): ?>
          <option value="<?= (int) $mg['id'] ?>" <?= in_array((int) $mg['id'], $editPrimaryIds, true) ? 'selected' : '' ?>><?= e($mg['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-6">
      <label class="gf-label">SVG Secondary Muscles (Yellow)</label>
      <select name="secondary_muscle_ids[]" multiple class="gf-select" size="4">
        <?php foreach ($muscleGroups as $mg): ?>
          <option value="<?= (int) $mg['id'] ?>" <?= in_array((int) $mg['id'], $editSecondaryIds, true) ? 'selected' : '' ?>><?= e($mg['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-12">
      <button type="submit" class="btn-gf"><i class="fa-solid fa-save"></i> <?= $editEx ? 'Update Exercise' : 'Create Exercise' ?></button>
    </div>
  </form>
</div>

<div class="gf-card">
  <div class="gf-card-head"><h2 class="gf-card-title"><i class="fa-solid fa-list"></i> All Exercises (<?= count($exercises) ?>)</h2></div>
  <div class="gf-table-wrap">
    <table class="gf-table">
      <thead><tr><th>Thumb</th><th>Name</th><th>Category</th><th>Primary</th><th>Equipment</th><th>Difficulty</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($exercises as $ex): ?>
          <tr>
            <td><img src="<?= e(exercise_image_url($ex['image_url'])) ?>" alt="" style="width:56px;height:36px;object-fit:cover;border-radius:6px;border:1px solid var(--gf-border);"></td>
            <td><strong><?= e($ex['name']) ?></strong></td>
            <td><span class="gf-badge badge-orange"><?= e($ex['category']) ?></span></td>
            <td class="small"><?= e($ex['primary_muscle']) ?></td>
            <td class="small"><?= e($ex['equipment']) ?></td>
            <td><span class="gf-badge <?= e(gf_difficulty_badge($ex['difficulty'])) ?>"><?= e($ex['difficulty']) ?></span></td>
            <td>
              <div class="d-flex gap-1">
                <a href="<?= e(url('admin/exercises.php?edit=' . (int) $ex['id'])) ?>" class="btn-gf-outline btn-gf-sm">Edit</a>
                <form method="post" class="m-0">
                  <?= gf_csrf_field() ?>
                  <input type="hidden" name="action" value="delete_exercise">
                  <input type="hidden" name="id" value="<?= (int) $ex['id'] ?>">
                  <button type="submit" class="btn-gf-danger btn-gf-sm" data-confirm="Delete <?= e($ex['name']) ?>?"><i class="fa-solid fa-trash"></i></button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php';
