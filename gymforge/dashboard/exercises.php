<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_auth();
$pdo = gf_db();

$search     = trim((string) ($_GET['q'] ?? ''));
$category   = trim((string) ($_GET['category'] ?? ''));
$muscleSlug = trim((string) ($_GET['muscle'] ?? ''));
$equipment  = trim((string) ($_GET['equipment'] ?? ''));
$difficulty = trim((string) ($_GET['difficulty'] ?? ''));

$muscleGroups = $pdo->query('SELECT * FROM muscle_groups ORDER BY body_region, name')->fetchAll();
$equipmentList = $pdo->query('SELECT DISTINCT equipment FROM exercises ORDER BY equipment ASC')->fetchAll(PDO::FETCH_COLUMN);

// Build filtered parameterized query
$sql = 'SELECT DISTINCT e.* FROM exercises e';
$params = [];
$where = ['1=1'];

if ($muscleSlug !== '') {
    $sql .= ' INNER JOIN exercise_muscles em ON em.exercise_id = e.id
              INNER JOIN muscle_groups mg ON mg.id = em.muscle_group_id';
    $where[] = 'mg.slug = ?';
    $params[] = $muscleSlug;
}
if ($search !== '') {
    $where[] = '(e.name LIKE ? OR e.primary_muscle LIKE ? OR e.description LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($category, EXERCISE_CATEGORIES, true)) {
    $where[] = 'e.category = ?';
    $params[] = $category;
}
if ($equipment !== '') {
    $where[] = 'e.equipment = ?';
    $params[] = $equipment;
}
if (in_array($difficulty, DIFFICULTY_LEVELS, true)) {
    $where[] = 'e.difficulty = ?';
    $params[] = $difficulty;
}

$sql .= ' WHERE ' . implode(' AND ', $where) . ' ORDER BY e.category, e.name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$exercises = $stmt->fetchAll();

// Map muscle slugs per exercise for instant SVG hover/click highlighting
$mapStmt = $pdo->query(
    'SELECT em.exercise_id, mg.slug, em.role
     FROM exercise_muscles em
     INNER JOIN muscle_groups mg ON mg.id = em.muscle_group_id'
);
$exMuscles = [];
foreach ($mapStmt->fetchAll() as $row) {
    $id = (int) $row['exercise_id'];
    $exMuscles[$id][$row['role']][] = $row['slug'];
}

$pageTitle = 'Exercise Library & Muscle Anatomy';
$pageSubtitle = count($exercises) . ' database-backed exercises with interactive front & back muscle highlighting';
$activeNav = 'exercises';
$mmId = 'libraryAnatomyMap';
$mmPrimary = $muscleSlug !== '' ? [$muscleSlug] : ['chest'];
$mmSecondary = $muscleSlug !== '' ? [] : ['triceps', 'anterior_delts'];
$mmInteractive = true;
$mmCaption = $muscleSlug !== '' ? 'Filtered by muscle: ' . $muscleSlug : 'Click any muscle region to filter exercises, or click "Preview Muscles" on any card.';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4 mb-4">
  <div class="col-xl-5">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-person"></i> Human Muscle Anatomy</h2>
        <?php if ($muscleSlug !== ''): ?>
          <a href="<?= e(url('dashboard/exercises.php')) ?>" class="btn-gf-outline btn-gf-sm">Clear Muscle</a>
        <?php endif; ?>
      </div>
      <?php require __DIR__ . '/../includes/muscle-map.php'; ?>
    </div>
  </div>

  <div class="col-xl-7">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-filter"></i> Search &amp; Filter Library</h2>
        <span class="gf-badge badge-orange" id="resultCountBadge"><?= count($exercises) ?> results</span>
      </div>

      <form method="get" action="<?= e(url('dashboard/exercises.php')) ?>" id="filterForm" class="row g-3">
        <div class="col-12">
          <label class="gf-label" for="q">Search Exercise Name or Muscle</label>
          <input type="search" id="q" name="q" class="gf-input" value="<?= e($search) ?>" placeholder="e.g. Bench Press, Squats, Deadlift...">
        </div>
        <div class="col-sm-6">
          <label class="gf-label" for="category">Category</label>
          <select id="category" name="category" class="gf-select">
            <option value="">All Categories (13)</option>
            <?php foreach (EXERCISE_CATEGORIES as $cat): ?>
              <option value="<?= e($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6">
          <label class="gf-label" for="muscle">Target Muscle Group</label>
          <select id="muscle" name="muscle" class="gf-select">
            <option value="">All Muscle Groups</option>
            <?php foreach ($muscleGroups as $mg): ?>
              <option value="<?= e($mg['slug']) ?>" <?= $muscleSlug === $mg['slug'] ? 'selected' : '' ?>>
                <?= e($mg['name']) ?> (<?= e($mg['body_region']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6">
          <label class="gf-label" for="equipment">Equipment</label>
          <select id="equipment" name="equipment" class="gf-select">
            <option value="">All Equipment</option>
            <?php foreach ($equipmentList as $eq): ?>
              <option value="<?= e($eq) ?>" <?= $equipment === $eq ? 'selected' : '' ?>><?= e($eq) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6">
          <label class="gf-label" for="difficulty">Difficulty</label>
          <select id="difficulty" name="difficulty" class="gf-select">
            <option value="">All Levels</option>
            <?php foreach (DIFFICULTY_LEVELS as $lvl): ?>
              <option value="<?= e($lvl) ?>" <?= $difficulty === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 d-flex gap-2 flex-wrap pt-1">
          <button type="submit" class="btn-gf"><i class="fa-solid fa-magnifying-glass"></i> Apply Filters</button>
          <a href="<?= e(url('dashboard/exercises.php')) ?>" class="btn-gf-outline">Reset All</a>
        </div>
      </form>

      <div class="mt-4 pt-3" style="border-top:1px solid var(--gf-border);">
        <div class="gf-label mb-2">Quick Category Chips</div>
        <div class="d-flex flex-wrap gap-2">
          <?php foreach (EXERCISE_CATEGORIES as $cat): ?>
            <a href="<?= e(url('dashboard/exercises.php?category=' . urlencode($cat))) ?>"
               class="gf-badge <?= $category === $cat ? 'badge-orange' : 'badge-muted' ?> text-decoration-none">
              <?= e($cat) ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="gf-ex-grid" id="exerciseGrid">
  <?php if (empty($exercises)): ?>
    <div class="gf-card text-center py-5" style="grid-column:1/-1;">
      <i class="fa-solid fa-magnifying-glass fa-2x mb-2" style="color:var(--gf-muted);"></i>
      <h3>No exercises matched your filters</h3>
      <p style="color:var(--gf-muted);">Try resetting filters or clicking another muscle group on the diagram.</p>
      <a href="<?= e(url('dashboard/exercises.php')) ?>" class="btn-gf btn-gf-sm">Show All Exercises</a>
    </div>
  <?php else: ?>
    <?php foreach ($exercises as $ex):
      $exId = (int) $ex['id'];
      $pSlugs = $exMuscles[$exId]['primary'] ?? [];
      $sSlugs = $exMuscles[$exId]['secondary'] ?? [];
      $caption = $ex['name'] . ' — Primary: ' . $ex['primary_muscle'] . ($ex['secondary_muscles'] ? ' | Secondary: ' . $ex['secondary_muscles'] : '');
    ?>
      <article class="gf-ex-card" data-name="<?= e(strtolower($ex['name'] . ' ' . $ex['primary_muscle'])) ?>">
        <a href="<?= e(url('dashboard/exercise-details.php?id=' . $exId)) ?>">
          <img src="<?= e(exercise_image_url($ex['image_url'])) ?>"
               data-fallback="<?= e(url('assets/images/exercise-fallback.svg')) ?>"
               alt="<?= e($ex['name']) ?>" class="gf-ex-thumb" loading="lazy">
        </a>
        <div class="gf-ex-body">
          <div class="d-flex justify-content-between align-items-center gap-2">
            <span class="gf-badge badge-orange"><?= e($ex['category']) ?></span>
            <span class="gf-badge <?= e(gf_difficulty_badge($ex['difficulty'])) ?>"><?= e($ex['difficulty']) ?></span>
          </div>
          <h3 class="gf-ex-name">
            <a href="<?= e(url('dashboard/exercise-details.php?id=' . $exId)) ?>" class="text-white"><?= e($ex['name']) ?></a>
          </h3>
          <div class="gf-ex-meta">
            <span><i class="fa-solid fa-bullseye me-1" style="color:var(--gf-accent);"></i><?= e($ex['primary_muscle']) ?></span>
            <span><i class="fa-solid fa-wrench me-1"></i><?= e($ex['equipment']) ?></span>
          </div>
          <div class="small" style="color:var(--gf-muted);">
            <?= (int) $ex['recommended_sets'] ?> sets &times; <?= e($ex['recommended_reps']) ?> &middot; Rest <?= e(gf_format_rest((int) $ex['rest_seconds'])) ?>
          </div>
          <div class="gf-ex-foot">
            <button type="button" class="btn-gf-outline btn-gf-sm flex-grow-1 js-preview-muscles"
              data-primary="<?= e(json_encode($pSlugs)) ?>"
              data-secondary="<?= e(json_encode($sSlugs)) ?>"
              data-caption="<?= e($caption) ?>">
              <i class="fa-solid fa-person"></i> Muscles
            </button>
            <a href="<?= e(url('dashboard/exercise-details.php?id=' . $exId)) ?>" class="btn-gf btn-gf-sm flex-grow-1">
              Details &rarr;
            </a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
// Live client-side refinement on top of server-filtered MySQL results
const qInput = document.getElementById('q');
const cards = Array.from(document.querySelectorAll('#exerciseGrid .gf-ex-card'));
const badge = document.getElementById('resultCountBadge');
if (qInput && cards.length) {
  qInput.addEventListener('input', () => {
    const term = qInput.value.trim().toLowerCase();
    let visible = 0;
    cards.forEach((c) => {
      const hit = !term || (c.dataset.name || '').includes(term);
      c.style.display = hit ? '' : 'none';
      if (hit) visible++;
    });
    if (badge) badge.textContent = `${visible} results`;
  });
}

// Highlight SVG muscles when user clicks "Muscles" button on any card
document.addEventListener('click', (e) => {
  const btn = e.target.closest('.js-preview-muscles');
  if (!btn) return;
  const p = JSON.parse(btn.dataset.primary || '[]');
  const s = JSON.parse(btn.dataset.secondary || '[]');
  window.gfHighlightMuscles('libraryAnatomyMap', p, s, btn.dataset.caption || '');
  document.getElementById('libraryAnatomyMap').scrollIntoView({ behavior: 'smooth', block: 'center' });
});

// Clicking an SVG muscle submits the filter form against MySQL
document.getElementById('libraryAnatomyMap')?.addEventListener('gf:muscle-select', (e) => {
  const slug = e.detail.slug || '';
  const sel = document.getElementById('muscle');
  if (sel) {
    sel.value = slug;
    document.getElementById('filterForm').submit();
  }
});
</script>
HTML;
require_once __DIR__ . '/../includes/footer.php';
