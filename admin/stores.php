<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('stores');

$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
$validAffTypes = ['tag', 'cuelinks', 'none'];

if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM stores WHERE id = ? LIMIT 1');
    $st->execute([$editId]);
    $editing = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/stores.php');
    }

    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['id'] ?? 0);
        if ($delId > 0) {
            $pdo->prepare('DELETE FROM stores WHERE id = ?')->execute([$delId]);
            log_admin_action('delete_store', 'store', $delId, 'Deleted store #' . $delId);
            flash_set('success', 'Store deleted.');
        }
        redirect('admin/stores.php');
    }

    $storeId  = (int) ($_POST['id'] ?? 0);
    $name     = trim((string) ($_POST['name'] ?? ''));
    $rawSlug  = trim((string) ($_POST['slug'] ?? ''));
    $domain   = strtolower(trim((string) ($_POST['domain'] ?? '')));
    $affType  = (string) ($_POST['affiliate_type'] ?? 'cuelinks');
    $affVal   = trim((string) ($_POST['affiliate_value'] ?? ''));
    $country  = geo_normalize_country((string) ($_POST['country'] ?? 'IN'));
    $logo     = trim((string) ($_POST['logo'] ?? ''));

    if (str_contains($domain, '://')) {
        $parsedHost = parse_url($domain, PHP_URL_HOST);
        $domain = is_string($parsedHost) ? strtolower($parsedHost) : $domain;
    }
    $domain = preg_replace('/^www\./i', '', trim($domain, "/ \t\n\r"));

    if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
        $errors['name'] = 'Store name must be between 2 and 80 characters.';
    }

    $slug = slugify($rawSlug !== '' ? $rawSlug : $name);
    if (mb_strlen($slug, 'UTF-8') > 100) {
        $errors['slug'] = 'Slug cannot exceed 100 characters.';
    } else {
        $dupStmt = $pdo->prepare('SELECT id FROM stores WHERE slug = ? AND id != ? LIMIT 1');
        $dupStmt->execute([$slug, $storeId]);
        if ($dupStmt->fetch()) {
            $errors['slug'] = 'This slug already exists.';
        }
    }

    if ($domain === '' || mb_strlen($domain, 'UTF-8') > 120 || !str_contains($domain, '.')) {
        $errors['domain'] = 'Please enter a valid domain (e.g. amazon.in).';
    }

    if (!in_array($affType, $validAffTypes, true)) {
        $errors['affiliate_type'] = 'Please select a valid affiliate type.';
    }

    if (mb_strlen($affVal, 'UTF-8') > 120) {
        $errors['affiliate_value'] = 'Affiliate value cannot exceed 120 characters.';
    }

    if (mb_strlen($logo, 'UTF-8') > 255) {
        $errors['logo'] = 'Logo URL cannot exceed 255 characters.';
    }

    if (empty($errors)) {
        if ($storeId > 0) {
            $upd = $pdo->prepare(
                'UPDATE stores
                 SET name = ?, slug = ?, logo = ?, domain = ?, country = ?, affiliate_type = ?, affiliate_value = ?
                 WHERE id = ?'
            );
            $upd->execute([
                $name,
                $slug,
                $logo !== '' ? $logo : null,
                $domain,
                $country,
                $affType,
                $affVal !== '' ? $affVal : null,
                $storeId,
            ]);
            get_stores(true);
            log_admin_action('update_store', 'store', $storeId, 'Updated store: ' . $name . ' (' . $domain . ', ' . $country . ')');
            flash_set('success', 'Store updated.');
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO stores (name, slug, logo, domain, country, affiliate_type, affiliate_value)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $name,
                $slug,
                $logo !== '' ? $logo : null,
                $domain,
                $country,
                $affType,
                $affVal !== '' ? $affVal : null,
            ]);
            get_stores(true);
            log_admin_action('create_store', 'store', (int) $pdo->lastInsertId(), 'Created store: ' . $name . ' (' . $domain . ', ' . $country . ')');
            flash_set('success', 'New store added.');
        }
        redirect('admin/stores.php');
    }

    $editing = [
        'id'              => $storeId,
        'name'            => $name,
        'slug'            => $rawSlug,
        'domain'          => $domain,
        'country'         => $country,
        'affiliate_type'  => $affType,
        'affiliate_value' => $affVal,
        'logo'            => $logo,
    ];
}

$stores = $pdo->query(
    'SELECT s.*,
            (SELECT COUNT(*) FROM deals d WHERE d.store_id = s.id) AS deal_count
     FROM stores s
     ORDER BY s.id ASC'
)->fetchAll();

$adminPageTitle = 'Stores';
require_once __DIR__ . '/_header.php';
?>

<div class="row g-4">
    <!-- Add / Edit Form -->
    <div class="col-lg-4">
        <div class="card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">
                <?= ($editing && !empty($editing['id'])) ? 'Edit Store' : 'Add New Store' ?>
            </h2>

            <form method="post" action="<?= e(url('admin/stores.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

                <div class="mb-3">
                    <label for="stName" class="form-label small fw-semibold">Store Name</label>
                    <input type="text" id="stName" name="name"
                           class="form-control <?= !empty($errors['name']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) ($editing['name'] ?? '')) ?>" maxlength="80" placeholder="Amazon">
                    <?php if (!empty($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="stSlug" class="form-label small fw-semibold">Slug (leave blank to auto-generate)</label>
                    <input type="text" id="stSlug" name="slug"
                           class="form-control <?= !empty($errors['slug']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) ($editing['slug'] ?? '')) ?>" maxlength="100" placeholder="amazon">
                    <?php if (!empty($errors['slug'])): ?><div class="field-error"><?= e($errors['slug']) ?></div><?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="stDomain" class="form-label small fw-semibold">Domain</label>
                    <input type="text" id="stDomain" name="domain"
                           class="form-control <?= !empty($errors['domain']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) ($editing['domain'] ?? '')) ?>" maxlength="120" placeholder="amazon.in">
                    <?php if (!empty($errors['domain'])): ?><div class="field-error"><?= e($errors['domain']) ?></div><?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="stCountry" class="form-label small fw-semibold">Region</label>
                    <select id="stCountry" name="country" class="form-select">
                        <?php $currStCountry = geo_normalize_country((string) ($editing['country'] ?? 'IN')); ?>
                        <option value="IN" <?= $currStCountry === 'IN' ? 'selected' : '' ?>>🇮🇳 India (IN)</option>
                        <option value="US" <?= $currStCountry === 'US' ? 'selected' : '' ?>>🇺🇸 United States (US)</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="stAffType" class="form-label small fw-semibold">Affiliate Type</label>
                    <select id="stAffType" name="affiliate_type"
                            class="form-select <?= !empty($errors['affiliate_type']) ? 'is-invalid' : '' ?>">
                        <?php $currType = (string) ($editing['affiliate_type'] ?? 'cuelinks'); ?>
                        <option value="tag" <?= $currType === 'tag' ? 'selected' : '' ?>>tag (Amazon / Direct param)</option>
                        <option value="cuelinks" <?= $currType === 'cuelinks' ? 'selected' : '' ?>>cuelinks</option>
                        <option value="none" <?= $currType === 'none' ? 'selected' : '' ?>>none</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="stAffVal" class="form-label small fw-semibold">Affiliate Value (optional)</label>
                    <input type="text" id="stAffVal" name="affiliate_value"
                           class="form-control <?= !empty($errors['affiliate_value']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) ($editing['affiliate_value'] ?? '')) ?>" maxlength="120" placeholder="Optional affiliate parameter">
                    <?php if (!empty($errors['affiliate_value'])): ?><div class="field-error"><?= e($errors['affiliate_value']) ?></div><?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="stLogo" class="form-label small fw-semibold">Logo URL / Path (optional)</label>
                    <input type="text" id="stLogo" name="logo"
                           class="form-control <?= !empty($errors['logo']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) ($editing['logo'] ?? '')) ?>" maxlength="255">
                    <?php if (!empty($errors['logo'])): ?><div class="field-error"><?= e($errors['logo']) ?></div><?php endif; ?>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary-custom w-100">
                        <?= ($editing && !empty($editing['id'])) ? 'Update Store' : 'Add Store' ?>
                    </button>
                    <?php if ($editing && !empty($editing['id'])): ?>
                        <a href="<?= e(url('admin/stores.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Stores Table -->
    <div class="col-lg-8">
        <div class="card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">All Stores (<?= count($stores) ?>)</h2>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Store</th>
                            <th>Domain</th>
                            <th>Affiliate</th>
                            <th class="text-end">Deals</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stores as $st): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        <span class="badge <?= strtoupper((string) ($st['country'] ?? 'IN')) === 'US' ? 'text-bg-primary' : 'text-bg-light border text-dark' ?> me-1" style="font-size: 0.65rem;">
                                            <?= e(geo_normalize_country((string) ($st['country'] ?? 'IN'))) ?>
                                        </span>
                                        <?= e((string) $st['name']) ?>
                                    </div>
                                    <div class="small text-muted-custom"><code><?= e((string) $st['slug']) ?></code></div>
                                </td>
                                <td class="small"><?= e((string) $st['domain']) ?></td>
                                <td class="small">
                                    <span class="badge text-bg-light border text-dark"><?= e((string) $st['affiliate_type']) ?></span>
                                    <?php if (!empty($st['affiliate_value'])): ?>
                                        <div class="text-muted-custom mt-1"><?= e((string) $st['affiliate_value']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end small"><?= (int) $st['deal_count'] ?></td>
                                <td class="text-end text-nowrap">
                                    <div class="dropdown admin-action-dropdown d-inline-block">
                                        <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                                data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li>
                                                <a href="<?= e(url('admin/stores.php?edit=' . (int) $st['id'])) ?>" class="dropdown-item">
                                                    Edit Store
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider my-1"></li>
                                            <li>
                                                <form method="post" action="<?= e(url('admin/stores.php')) ?>" class="m-0"
                                                      onsubmit="return confirm('Delete this store?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $st['id'] ?>">
                                                    <button type="submit" class="dropdown-item text-danger">Delete Store</button>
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
