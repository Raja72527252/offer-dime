<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$user = current_user();
$dealId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

if ($dealId <= 0) {
    flash_set('error', 'Invalid deal ID.');
    redirect('profile.php#my-deals');
}

$stmt = $pdo->prepare('SELECT * FROM deals WHERE id = ? AND user_id = ? LIMIT 1');
$stmt->execute([$dealId, (int) $user['id']]);
$deal = $stmt->fetch();

if (!$deal) {
    flash_set('error', 'Deal not found.');
    redirect('profile.php#my-deals');
}

if (!user_can_modify_deal($deal, $user)) {
    flash_set('error', 'Editing is locked (only allowed while pending or within 30 minutes of posting).');
    redirect('profile.php#my-deals');
}

$stores = get_stores();
$categories = get_categories();
$storeMap = [];
foreach ($stores as $st) {
    $storeMap[(int) $st['id']] = $st;
}
$catMap = [];
foreach ($categories as $ct) {
    $catMap[(int) $ct['id']] = $ct;
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('deal-edit.php?id=' . $dealId);
    }

    $action = trim((string) ($_POST['action'] ?? 'save'));

    if ($action === 'delete') {
        $imgStmt = $pdo->prepare('SELECT image FROM deals WHERE id = ? AND user_id = ? LIMIT 1');
        $imgStmt->execute([$dealId, (int) $user['id']]);
        $mainImg = (string) ($imgStmt->fetchColumn() ?: '');

        $galStmt = $pdo->prepare('SELECT image_path FROM deal_images WHERE deal_id = ?');
        $galStmt->execute([$dealId]);
        $galPaths = $galStmt->fetchAll(PDO::FETCH_COLUMN);

        $pdo->prepare('DELETE FROM deals WHERE id = ? AND user_id = ?')->execute([$dealId, (int) $user['id']]);

        delete_deal_image_file($mainImg);
        foreach ($galPaths as $gp) {
            delete_deal_image_file((string) $gp);
        }

        flash_set('success', 'Your deal has been deleted.');
        redirect('profile.php#my-deals');
    }

    $rawUrl      = trim((string) ($_POST['url'] ?? ''));
    $title       = trim((string) ($_POST['title'] ?? ''));
    $priceRaw    = trim((string) ($_POST['price'] ?? ''));
    $mrpRaw      = trim((string) ($_POST['mrp'] ?? ''));
    $storeId     = (int) ($_POST['store_id'] ?? 0);
    $categoryId  = (int) ($_POST['category_id'] ?? 0);
    $feedSection = (string) ($_POST['feed_section'] ?? 'new');
    if (!in_array($feedSection, ['hot', 'new', 'trending'], true)) {
        $feedSection = 'new';
    }
    $couponCode  = trim((string) ($_POST['coupon_code'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $expiresRaw  = trim((string) ($_POST['expires_at'] ?? ''));

    $cleanedUrl = '';
    if ($rawUrl === '' || mb_strlen($rawUrl, 'UTF-8') > 2000 || !is_http_url($rawUrl)) {
        $errors['url'] = 'Please enter a valid product link (https://...).';
    } elseif (is_shortener_url($rawUrl)) {
        $errors['url'] = 'Do not use shortened links.';
    } elseif (is_blocked_domain_url($rawUrl)) {
        $errors['url'] = 'This domain is not allowed.';
    } else {
        $cleanedUrl = clean_deal_url($rawUrl);
    }

    $titleLen = mb_strlen($title, 'UTF-8');
    if ($titleLen < 10 || $titleLen > 200) {
        $errors['title'] = 'Title must be between 10 and 200 characters.';
    } elseif (find_blocked_word($title) !== null) {
        $errors['title'] = 'Your title contains restricted words.';
    }

    if (!isset($catMap[$categoryId])) {
        $errors['category_id'] = 'Please select a category.';
    }
    $isFreebie = isset($catMap[$categoryId]) && ($catMap[$categoryId]['slug'] === 'freebies');

    if ($storeId <= 0 && $cleanedUrl !== '') {
        $detected = detect_store_id($cleanedUrl, $stores);
        if ($detected !== null) {
            $storeId = $detected;
        }
    }
    if (!isset($storeMap[$storeId])) {
        $errors['store_id'] = 'Please select a store.';
    }

    $price = null;
    if ($priceRaw === '') {
        if (!$isFreebie) {
            $errors['price'] = 'Please enter a deal price.';
        }
    } elseif (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
        $errors['price'] = 'Deal price must be 0 or greater.';
    } else {
        $price = round((float) $priceRaw, 2);
    }

    $mrp = null;
    if ($mrpRaw !== '') {
        if (!is_numeric($mrpRaw) || (float) $mrpRaw < 0) {
            $errors['mrp'] = 'Please enter a valid MRP.';
        } else {
            $mrp = round((float) $mrpRaw, 2);
            if ($price !== null && $mrp < $price) {
                $errors['mrp'] = 'MRP cannot be lower than the deal price.';
            }
        }
    }

    if ($couponCode !== '' && mb_strlen($couponCode, 'UTF-8') > 60) {
        $errors['coupon_code'] = 'Coupon code cannot exceed 60 characters.';
    } elseif ($couponCode !== '' && find_blocked_word($couponCode) !== null) {
        $errors['coupon_code'] = 'Coupon code contains restricted words.';
    }

    if ($description !== '' && mb_strlen($description, 'UTF-8') > 3000) {
        $errors['description'] = 'Description cannot exceed 3000 characters.';
    } elseif ($description !== '' && find_blocked_word($description) !== null) {
        $errors['description'] = 'Description contains restricted words.';
    }

    $expiresAt = null;
    if ($expiresRaw !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $expiresRaw);
        if (!$dt || $dt->format('Y-m-d') !== $expiresRaw || $expiresRaw < date('Y-m-d')) {
            $errors['expires_at'] = 'Expiry date must be today or in the future.';
        } else {
            $expiresAt = $expiresRaw . ' 23:59:59';
        }
    }

    if (empty($errors)) {
        $pdo->prepare(
            'UPDATE deals
             SET title = ?, url = ?, price = ?, mrp = ?, store_id = ?, category_id = ?,
                 feed_section = ?, coupon_code = ?, description = ?, expires_at = ?
             WHERE id = ? AND user_id = ?'
        )->execute([
            $title,
            $cleanedUrl,
            $price,
            $mrp,
            $storeId,
            $categoryId,
            $feedSection,
            $couponCode !== '' ? $couponCode : null,
            $description !== '' ? $description : null,
            $expiresAt,
            $dealId,
            (int) $user['id'],
        ]);

        if ((string) $deal['status'] === 'approved') {
            convert_deal_affiliate_url($dealId);
        }

        flash_set('success', 'Your deal has been updated.');
        redirect('profile.php#my-deals');
    }

    $deal['title']        = $title;
    $deal['url']          = $rawUrl;
    $deal['price']        = $priceRaw;
    $deal['mrp']          = $mrpRaw;
    $deal['store_id']     = $storeId;
    $deal['category_id']  = $categoryId;
    $deal['feed_section'] = $feedSection;
    $deal['coupon_code']  = $couponCode;
    $deal['description']  = $description;
    $deal['expires_at']   = $expiresRaw;
}

$expDateVal = '';
if (!empty($deal['expires_at'])) {
    $ts = strtotime((string) $deal['expires_at']);
    $expDateVal = $ts ? date('Y-m-d', $ts) : (string) $deal['expires_at'];
}

$pageTitle = 'Edit My Deal';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card p-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h1 class="h4 fw-bold mb-1">Edit My Deal</h1>
                    <p class="small text-muted-custom mb-0">
                        You can edit or delete your deal while it is pending review or within 30 minutes of posting.
                    </p>
                </div>
                <a href="<?= e(url('profile.php#my-deals')) ?>" class="btn btn-light border btn-sm">&larr; Back to My Deals</a>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger py-2 small" role="alert">
                    <?= e($errors['form'] ?? reset($errors)) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('deal-edit.php?id=' . $dealId)) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $dealId ?>">
                <input type="hidden" name="action" value="save">

                <div class="mb-3">
                    <label for="edUrl" class="form-label small fw-semibold">Product URL</label>
                    <input type="url" id="edUrl" name="url" class="form-control <?= !empty($errors['url']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) $deal['url']) ?>" required>
                </div>

                <div class="mb-3">
                    <label for="edTitle" class="form-label small fw-semibold">Deal Title</label>
                    <input type="text" id="edTitle" name="title" class="form-control <?= !empty($errors['title']) ? 'is-invalid' : '' ?>"
                           value="<?= e((string) $deal['title']) ?>" maxlength="200" required>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label for="edPrice" class="form-label small fw-semibold">Deal Price (&#8377;)</label>
                        <input type="number" step="0.01" min="0" id="edPrice" name="price" class="form-control <?= !empty($errors['price']) ? 'is-invalid' : '' ?>"
                               value="<?= e((string) ($deal['price'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="edMrp" class="form-label small fw-semibold">MRP (&#8377;)</label>
                        <input type="number" step="0.01" min="0" id="edMrp" name="mrp" class="form-control <?= !empty($errors['mrp']) ? 'is-invalid' : '' ?>"
                               value="<?= e((string) ($deal['mrp'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="edStore" class="form-label small fw-semibold">Store</label>
                        <select id="edStore" name="store_id" class="form-select">
                            <?php foreach ($stores as $st): ?>
                                <option value="<?= (int) $st['id'] ?>" <?= (int) $deal['store_id'] === (int) $st['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $st['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="edCat" class="form-label small fw-semibold">Category</label>
                        <select id="edCat" name="category_id" class="form-select">
                            <?php foreach ($categories as $ct): ?>
                                <option value="<?= (int) $ct['id'] ?>" <?= (int) $deal['category_id'] === (int) $ct['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $ct['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label for="edSection" class="form-label small fw-semibold">Feed Tab</label>
                        <select id="edSection" name="feed_section" class="form-select">
                            <?php $sec = (string) ($deal['feed_section'] ?? 'new'); ?>
                            <option value="hot" <?= $sec === 'hot' ? 'selected' : '' ?>>Top Brand</option>
                            <option value="new" <?= $sec === 'new' ? 'selected' : '' ?>>New</option>
                            <option value="trending" <?= $sec === 'trending' ? 'selected' : '' ?>>Trending</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="edCoupon" class="form-label small fw-semibold">Coupon Code (optional)</label>
                        <input type="text" id="edCoupon" name="coupon_code" class="form-control"
                               value="<?= e((string) ($deal['coupon_code'] ?? '')) ?>" maxlength="60">
                    </div>
                    <div class="col-md-4">
                        <label for="edExp" class="form-label small fw-semibold">Expiry Date (optional)</label>
                        <input type="date" id="edExp" name="expires_at" class="form-control" min="<?= date('Y-m-d') ?>"
                               value="<?= e($expDateVal) ?>">
                    </div>
                </div>

                <div class="mb-4">
                    <label for="edDesc" class="form-label small fw-semibold">Description (optional)</label>
                    <textarea id="edDesc" name="description" rows="4" class="form-control" maxlength="3000"><?= e((string) ($deal['description'] ?? '')) ?></textarea>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <button type="submit" class="btn btn-primary-custom px-4">Save Changes</button>
                    <button type="submit" name="action" value="delete"
                            class="btn btn-outline-danger btn-sm"
                            onclick="return confirm('Delete this deal permanently?');">
                        Delete Deal
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
