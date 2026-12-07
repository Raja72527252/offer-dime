<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('categories');

$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;

if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM categories WHERE id = ? LIMIT 1');
    $st->execute([$editId]);
    $editing = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/categories.php');
    }

    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        if ($delId > 0) {
            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM deals WHERE category_id = ?');
            $cntStmt->execute([$delId]);
            if ((int) $cntStmt->fetchColumn() > 0) {
                flash_set('error', 'This category has deals assigned. Move or delete those deals first.');
            } else {
                $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$delId]);
                log_admin_action('delete_category', 'category', $delId, 'Deleted category #' . $delId);
                flash_set('success', 'Category deleted.');
            }
        }
        redirect('admin/categories.php');
    }

    // Add or update category
    $catId     = (int) ($_POST['id'] ?? 0);
    $name      = trim((string) ($_POST['name'] ?? ''));
    $rawSlug   = trim((string) ($_POST['slug'] ?? ''));
    $icon      = trim((string) ($_POST['icon'] ?? ''));
    $sortOrder = (int) ($_POST['sort_order'] ?? 0);

    if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
        $errors['name'] = 'Category name must be between 2 and 80 characters.';
    }

    $slug = slugify($rawSlug !== '' ? $rawSlug : $name);
    if (mb_strlen($slug, 'UTF-8') > 100) {
        $errors['slug'] = 'Slug cannot exceed 100 characters.';
    } else {
        $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE slug = ? AND id != ? LIMIT 1');
        $dupStmt->execute([$slug, $catId]);
        if ($dupStmt->fetch()) {
            $errors['slug'] = 'This slug already exists.';
        }
    }

    if (mb_strlen($icon, 'UTF-8') > 50) {
        $errors['icon'] = 'Icon cannot exceed 50 characters.';
    }

    if (empty($errors)) {
        if ($catId > 0) {
            $upd = $pdo->prepare(
                'UPDATE categories SET name = ?, slug = ?, icon = ?, sort_order = ? WHERE id = ?'
            );
            $upd->execute([$name, $slug, $icon !== '' ? $icon : null, $sortOrder, $catId]);
            log_admin_action('update_category', 'category', $catId, 'Updated category: ' . $name);
            flash_set('success', 'Category updated.');
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO categories (name, slug, icon, sort_order) VALUES (?, ?, ?, ?)'
            );
            $ins->execute([$name, $slug, $icon !== '' ? $icon : null, $sortOrder]);
            log_admin_action('create_category', 'category', (int) $pdo->lastInsertId(), 'Created category: ' . $name);
            flash_set('success', 'New category added.');
        }
        redirect('admin/categories.php');
    }

    $editing = [
        'id'         => $catId,
        'name'       => $name,
        'slug'       => $rawSlug,
        'icon'       => $icon,
        'sort_order' => $sortOrder,
    ];
}

$categories = $pdo->query(
    'SELECT c.*,
            (SELECT COUNT(*) FROM deals d WHERE d.category_id = c.id) AS deal_count
     FROM categories c
     ORDER BY c.sort_order ASC, c.id ASC'
)->fetchAll();

$adminPageTitle = 'Categories';
require_once __DIR__ . '/_header.php';
?>

<div class="row g-4">
    <!-- Add / Edit Form -->
    <div class="col-lg-4">
        <div class="card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">
                <?= ($editing && !empty($editing['id'])) ? 'Edit Category' : 'Add New Category' ?>
            </h2>

            <form method="post" action="<?= e(url('admin/categories.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

                <div class="mb-3">
                    <label for="catName" class="form-label small fw-semibold">Name</label>
                    <input type="text" id="catName" name="name"
                           class="form-control <?= !empty($errors['name']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) ($editing['name'] ?? '')) ?>" maxlength="80" placeholder="e.g. Mobiles">
                    <?php if (!empty($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="catSlug" class="form-label small fw-semibold">Slug (leave blank to auto-generate)</label>
                    <input type="text" id="catSlug" name="slug"
                           class="form-control <?= !empty($errors['slug']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) ($editing['slug'] ?? '')) ?>" maxlength="100" placeholder="mobiles">
                    <?php if (!empty($errors['slug'])): ?><div class="field-error"><?= e($errors['slug']) ?></div><?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="catIcon" class="form-label small fw-semibold">Icon (optional)</label>
                    <input type="text" id="catIcon" name="icon"
                           class="form-control <?= !empty($errors['icon']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) ($editing['icon'] ?? '')) ?>" maxlength="50" placeholder="phone">
                    <?php if (!empty($errors['icon'])): ?><div class="field-error"><?= e($errors['icon']) ?></div><?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="catSort" class="form-label small fw-semibold">Sort Order</label>
                    <input type="number" id="catSort" name="sort_order" class="form-control"
                           value="<?= (int) ($editing['sort_order'] ?? 0) ?>">
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary-custom w-100">
                        <?= ($editing && !empty($editing['id'])) ? 'Update Category' : 'Add Category' ?>
                    </button>
                    <?php if ($editing && !empty($editing['id'])): ?>
                        <a href="<?= e(url('admin/categories.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Categories Table -->
    <div class="col-lg-8">
        <div class="card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">All Categories (<?= count($categories) ?>)</h2>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Order</th>
                            <th>Name</th>
                            <th>Slug</th>
                            <th class="text-end">Deals</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td class="small text-muted-custom"><?= (int) $cat['sort_order'] ?></td>
                                <td class="fw-semibold"><?= e((string) $cat['name']) ?></td>
                                <td class="small text-muted-custom"><code><?= e((string) $cat['slug']) ?></code></td>
                                <td class="text-end small"><?= (int) $cat['deal_count'] ?></td>
                                <td class="text-end text-nowrap">
                                    <div class="dropdown admin-action-dropdown d-inline-block">
                                        <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                                data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li>
                                                <a href="<?= e(url('admin/categories.php?edit=' . (int) $cat['id'])) ?>" class="dropdown-item">
                                                    Edit Category
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider my-1"></li>
                                            <li>
                                                <form method="post" action="<?= e(url('admin/categories.php')) ?>" class="m-0"
                                                      onsubmit="return confirm('Delete this category?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                                    <button type="submit" class="dropdown-item text-danger">Delete Category</button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
