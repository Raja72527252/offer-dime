<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('deals');

$dealId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($dealId <= 0) {
    flash_set('error', 'Invalid deal ID.');
    redirect('admin/deals.php');
}

$stmt = $pdo->prepare(
    'SELECT d.*, s.name AS store_name, s.affiliate_type, s.affiliate_value
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     WHERE d.id = ?
     LIMIT 1'
);
$stmt->execute([$dealId]);
$deal = $stmt->fetch();

if (!$deal) {
    flash_set('error', 'Deal not found.');
    redirect('admin/deals.php');
}

$stores = get_stores();
$categories = get_categories();
$errors = [];

$storeMap = [];
foreach ($stores as $s) {
    $storeMap[(int) $s['id']] = $s;
}
$storeIds = array_keys($storeMap);
$catIds = array_map(static fn (array $c): int => (int) $c['id'], $categories);
$validStatuses = ['pending', 'approved', 'rejected', 'expired'];
$validFeedSections = ['hot', 'new', 'trending'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid security token.';
    } else {
        $title       = trim((string) ($_POST['title'] ?? ''));
        $rawUrl      = trim((string) ($_POST['url'] ?? ''));
        $priceRaw    = trim((string) ($_POST['price'] ?? ''));
        $mrpRaw      = trim((string) ($_POST['mrp'] ?? ''));
        $storeId     = (int) ($_POST['store_id'] ?? 0);
        $categoryId  = (int) ($_POST['category_id'] ?? 0);
        $couponCode  = trim((string) ($_POST['coupon_code'] ?? ''));
        $status      = (string) ($_POST['status'] ?? 'pending');
        $feedSection = (string) ($_POST['feed_section'] ?? ($deal['feed_section'] ?? 'new'));
        if (!in_array($feedSection, $validFeedSections, true)) {
            $feedSection = 'new';
        }
        $dealCountry = geo_normalize_country((string) ($_POST['country'] ?? ($deal['country'] ?? 'IN')));
        $dealCurrency = geo_currency_for_country($dealCountry);
        $rejectReason = trim((string) ($_POST['reject_reason'] ?? ''));
        $expiresRaw  = trim((string) ($_POST['expires_at'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        if (mb_strlen($title, 'UTF-8') < 10 || mb_strlen($title, 'UTF-8') > 200) {
            $errors['title'] = 'Title must be between 10 and 200 characters.';
        }

        if ($rawUrl === '' || mb_strlen($rawUrl, 'UTF-8') > 2000 || !is_http_url($rawUrl)) {
            $errors['url'] = 'Please enter a valid http/https URL.';
        }

        if (!in_array($categoryId, $catIds, true)) {
            $errors['category_id'] = 'Please select a category.';
        }

        $finalStoreId = null;
        if ($storeId > 0) {
            if (!in_array($storeId, $storeIds, true)) {
                $errors['store_id'] = 'Please select a valid store.';
            } else {
                $finalStoreId = $storeId;
            }
        }

        $price = null;
        if ($priceRaw !== '') {
            if (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
                $errors['price'] = 'Price must be 0 or greater.';
            } else {
                $price = round((float) $priceRaw, 2);
            }
        }

        $mrp = null;
        if ($mrpRaw !== '') {
            if (!is_numeric($mrpRaw) || (float) $mrpRaw < 0) {
                $errors['mrp'] = 'Please enter a valid MRP.';
            } else {
                $mrp = round((float) $mrpRaw, 2);
                if ($price !== null && $mrp < $price) {
                    $errors['mrp'] = 'MRP cannot be lower than price.';
                }
            }
        }

        if (!in_array($status, $validStatuses, true)) {
            $errors['status'] = 'Invalid status.';
        }

        if ($couponCode !== '' && mb_strlen($couponCode, 'UTF-8') > 60) {
            $errors['coupon_code'] = 'Coupon code cannot exceed 60 characters.';
        }

        if ($description !== '' && mb_strlen($description, 'UTF-8') > 3000) {
            $errors['description'] = 'Description cannot exceed 3000 characters.';
        }

        $expiresAt = null;
        if ($expiresRaw !== '') {
            $dt = DateTime::createFromFormat('Y-m-d', $expiresRaw);
            if (!$dt || $dt->format('Y-m-d') !== $expiresRaw) {
                $errors['expires_at'] = 'Please enter a valid expiry date.';
            } else {
                $expiresAt = $expiresRaw . ' 23:59:59';
            }
        }

        $newUploadedPaths = [];
        $removeIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['remove_image_ids'] ?? [])), static fn (int $id): bool => $id > 0)));
        $coverImageId = (int) ($_POST['cover_image_id'] ?? 0);

        if (empty($errors)) {
            $currImgStmt = $pdo->prepare('SELECT id, image_path FROM deal_images WHERE deal_id = ? ORDER BY sort_order ASC, id ASC');
            $currImgStmt->execute([$dealId]);
            $currImages = $currImgStmt->fetchAll();

            $remainingCount = 0;
            foreach ($currImages as $ci) {
                if (!in_array((int) $ci['id'], $removeIds, true)) {
                    $remainingCount++;
                }
            }

            $filesInput = $_FILES['images'] ?? ($_FILES['image'] ?? []);
            if (!empty($filesInput)) {
                $allowedMore = max(0, 6 - $remainingCount);
                $upload = handle_multi_image_upload($filesInput, 6);
                if ($upload['error'] !== null) {
                    $errors['image'] = $upload['error'];
                } elseif (!empty($upload['paths'])) {
                    if (count($upload['paths']) > $allowedMore) {
                        foreach ($upload['paths'] as $upPath) {
                            delete_deal_image_file($upPath);
                        }
                        $errors['image'] = 'Maximum 6 images allowed per deal (' . $allowedMore . ' slot' . ($allowedMore === 1 ? '' : 's') . ' left).';
                    } else {
                        $newUploadedPaths = $upload['paths'];
                    }
                }
            }
        }

        if (empty($errors)) {
            $cleanedUrl = clean_deal_url($rawUrl);
            $finalUrl = $cleanedUrl;
            if ($status === 'approved' && $finalStoreId !== null && isset($storeMap[$finalStoreId])) {
                $selStore = $storeMap[$finalStoreId];
                $finalUrl = make_affiliate_url(
                    $cleanedUrl,
                    $selStore['affiliate_type'] ?? null,
                    $selStore['affiliate_value'] ?? null
                ) ?: $cleanedUrl;
            }
            $newSlug = mb_substr(slugify($title), 0, 190, 'UTF-8') . '-' . $dealId;

            $oldPriceVal = ($deal['price'] !== null && $deal['price'] !== '') ? (float) $deal['price'] : null;
            $previousPriceVal = ($deal['previous_price'] !== null && $deal['previous_price'] !== '') ? (float) $deal['previous_price'] : null;
            if ($oldPriceVal !== null && $price !== null && $price < $oldPriceVal) {
                $previousPriceVal = round($oldPriceVal, 2);
            } elseif ($price !== null && $previousPriceVal !== null && $price >= $previousPriceVal) {
                $previousPriceVal = null;
            }

            $upd = $pdo->prepare(
                'UPDATE deals
                 SET title = ?, slug = ?, url = ?, price = ?, mrp = ?, previous_price = ?, store_id = ?, category_id = ?,
                     coupon_code = ?, status = ?, feed_section = ?, country = ?, currency = ?, reject_reason = ?, expires_at = ?, description = ?
                 WHERE id = ?'
            );
            $upd->execute([
                $title,
                $newSlug,
                $finalUrl,
                $price,
                $mrp,
                $previousPriceVal,
                $finalStoreId,
                $categoryId,
                $couponCode !== '' ? $couponCode : null,
                $status,
                $feedSection,
                $dealCountry,
                $dealCurrency,
                ($status === 'rejected' && $rejectReason !== '') ? mb_substr($rejectReason, 0, 255, 'UTF-8') : null,
                $expiresAt,
                $description !== '' ? $description : null,
                $dealId,
            ]);

            // Remove deleted gallery images
            if (!empty($removeIds)) {
                $placeholders = implode(',', array_fill(0, count($removeIds), '?'));
                $delFetch = $pdo->prepare("SELECT id, image_path FROM deal_images WHERE deal_id = ? AND id IN ({$placeholders})");
                $delFetch->execute(array_merge([$dealId], $removeIds));
                foreach ($delFetch->fetchAll() as $delRow) {
                    delete_deal_image_file((string) $delRow['image_path']);
                }
                $pdo->prepare("DELETE FROM deal_images WHERE deal_id = ? AND id IN ({$placeholders})")
                    ->execute(array_merge([$dealId], $removeIds));
            }

            // Append newly uploaded images
            if (!empty($newUploadedPaths)) {
                add_deal_images($dealId, $newUploadedPaths);
            }

            // Reorder cover image if admin selected one
            if ($coverImageId > 0 && !in_array($coverImageId, $removeIds, true)) {
                $allRowsStmt = $pdo->prepare('SELECT id FROM deal_images WHERE deal_id = ? ORDER BY sort_order ASC, id ASC');
                $allRowsStmt->execute([$dealId]);
                $allRowIds = array_map('intval', $allRowsStmt->fetchAll(PDO::FETCH_COLUMN));
                if (in_array($coverImageId, $allRowIds, true)) {
                    $ordered = [$coverImageId];
                    foreach ($allRowIds as $rid) {
                        if ($rid !== $coverImageId) {
                            $ordered[] = $rid;
                        }
                    }
                    $ordUpd = $pdo->prepare('UPDATE deal_images SET sort_order = ? WHERE id = ? AND deal_id = ?');
                    foreach ($ordered as $idx => $rid) {
                        $ordUpd->execute([$idx, $rid, $dealId]);
                    }
                }
            }

            sync_deal_cover_image($dealId);

            if ($status === 'approved') {
                convert_deal_affiliate_url($dealId);
                award_deal_approval_points($dealId);
                if (($deal['status'] ?? '') !== 'approved' && $dealCountry === 'IN') {
                    send_deal_to_telegram($dealId, 'approved');
                }
                if (function_exists('seo_indexnow_ping_deals')) {
                    seo_indexnow_ping_deals($pdo, [$dealId]);
                }
            }

            log_admin_action('edit_deal', 'deal', $dealId, 'Edited deal #' . $dealId . ' (status=' . $status . ')');
            flash_set('success', $status === 'approved' ? 'Deal updated & affiliate URL applied.' : 'Deal updated.');
            redirect('admin/deals.php');
        }

        $deal = array_merge($deal, [
            'title'         => $title,
            'url'           => $rawUrl,
            'price'         => $priceRaw,
            'mrp'           => $mrpRaw,
            'store_id'      => $storeId,
            'category_id'   => $categoryId,
            'coupon_code'   => $couponCode,
            'status'        => $status,
            'country'       => $dealCountry,
            'currency'      => $dealCurrency,
            'reject_reason' => $rejectReason,
            'description'   => $description,
            'expires_at'    => $expiresRaw !== '' ? ($expiresRaw . ' 23:59:59') : null,
        ]);
    }
}

$expDateVal = !empty($deal['expires_at']) ? date('Y-m-d', strtotime((string) $deal['expires_at'])) : '';
$currentStoreAffType = (string) ($deal['affiliate_type'] ?? '');
$currentStoreAffVal = isset($deal['affiliate_value']) ? (string) $deal['affiliate_value'] : null;
$convertedAffiliateUrl = is_http_url((string) $deal['url'])
    ? make_affiliate_url(clean_deal_url((string) $deal['url']), $currentStoreAffType, $currentStoreAffVal)
    : '';
$isAffiliateTagApplied = ($currentStoreAffType === 'tag' && str_contains((string) $deal['url'], 'tag='));
$goTrackingUrl = url('go.php?id=' . $dealId);

$adminPageTitle = 'Edit Deal #' . $dealId;
require_once __DIR__ . '/_header.php';
?>

<div class="card p-3 p-md-4" style="max-width: 860px;">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h5 fw-bold mb-0">Edit Deal (#<?= $dealId ?>)</h2>
        <a href="<?= e(url('admin/deals.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Back to Deals</a>
    </div>

    <!-- Live Clicks & Views Summary -->
    <div class="row g-2 mb-4">
        <div class="col-sm-4">
            <div class="p-3 rounded-3 border bg-light-subtle h-100">
                <div class="small text-muted-custom fw-semibold d-flex align-items-center justify-content-between">
                    <span>URL Clicks</span>
                    <span class="badge rounded-pill text-bg-success-subtle text-success border border-success-subtle">Live</span>
                </div>
                <div class="fs-4 fw-bold tabular-nums mt-1" style="color: var(--primary);" data-deal-clicks="<?= $dealId ?>">
                    <?= number_format((int) ($deal['clicks'] ?? 0)) ?>
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="p-3 rounded-3 border bg-light-subtle h-100">
                <div class="small text-muted-custom fw-semibold">Deal Page Views</div>
                <div class="fs-4 fw-bold tabular-nums mt-1" data-deal-views="<?= $dealId ?>">
                    <?= number_format((int) ($deal['views'] ?? 0)) ?>
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="p-3 rounded-3 border bg-light-subtle h-100">
                <div class="small text-muted-custom fw-semibold">Affiliate Tracking Link</div>
                <div class="small text-truncate mt-1">
                    <a href="<?= e($goTrackingUrl) ?>" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none">
                        <?= e($goTrackingUrl) ?>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($errors['form'])): ?>
        <div class="alert alert-danger py-2 small"><?= e($errors['form']) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('admin/deal-edit.php?id=' . $dealId)) ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $dealId ?>">

        <div class="mb-3">
            <label for="editTitle" class="form-label fw-semibold small">Title</label>
            <input type="text" id="editTitle" name="title"
                   class="form-control <?= !empty($errors['title']) ? 'is-invalid' : '' ?>"
                   value="<?= e((string) $deal['title']) ?>" maxlength="200">
            <?php if (!empty($errors['title'])): ?><div class="field-error"><?= e($errors['title']) ?></div><?php endif; ?>
        </div>

        <div class="mb-3">
            <label for="editUrl" class="form-label fw-semibold small">Product URL (Affiliate URL Saved When Approved)</label>
            <input type="url" id="editUrl" name="url"
                   class="form-control <?= !empty($errors['url']) ? 'is-invalid' : '' ?>"
                   value="<?= e((string) $deal['url']) ?>" maxlength="2000">
            <?php if (!empty($errors['url'])): ?><div class="field-error"><?= e($errors['url']) ?></div><?php endif; ?>
            <?php if ($convertedAffiliateUrl !== '' && $currentStoreAffType === 'tag'): ?>
                <div class="mt-2 p-2 px-3 rounded-3 border" style="background-color: var(--primary-soft); border-color: var(--primary-border) !important;">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                        <div>
                            <?php if ($isAffiliateTagApplied): ?>
                                <span class="badge text-bg-success me-1">Changed Affiliate URL (Published)</span>
                            <?php else: ?>
                                <span class="badge text-bg-warning text-dark me-1">Auto-Converted URL on Approve</span>
                            <?php endif; ?>
                            <code id="convertedAffUrlText" class="text-dark"><?= e($convertedAffiliateUrl) ?></code>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light border btn-sm py-0 px-2" data-copy-target="convertedAffUrlText">Copy</button>
                            <a href="<?= e($convertedAffiliateUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary-custom btn-sm py-0 px-2">Open</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php $currEditCountry = geo_normalize_country((string) ($deal['country'] ?? 'IN')); $currEditSym = ($currEditCountry === 'US') ? '$' : '&#8377;'; ?>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label for="editPrice" class="form-label fw-semibold small">Price (<?= $currEditSym ?>)</label>
                <input type="number" step="0.01" min="0" id="editPrice" name="price"
                       class="form-control <?= !empty($errors['price']) ? 'is-invalid' : '' ?>"
                       value="<?= e((string) ($deal['price'] ?? '')) ?>">
                <?php if (!empty($errors['price'])): ?><div class="field-error"><?= e($errors['price']) ?></div><?php endif; ?>
            </div>
            <div class="col-md-4">
                <label for="editMrp" class="form-label fw-semibold small"><?= $currEditCountry === 'US' ? 'Reg. Price ($)' : 'MRP (&#8377;)' ?></label>
                <input type="number" step="0.01" min="0" id="editMrp" name="mrp"
                       class="form-control <?= !empty($errors['mrp']) ? 'is-invalid' : '' ?>"
                       value="<?= e((string) ($deal['mrp'] ?? '')) ?>">
                <?php if (!empty($errors['mrp'])): ?><div class="field-error"><?= e($errors['mrp']) ?></div><?php endif; ?>
            </div>
            <div class="col-md-4">
                <label for="editCoupon" class="form-label fw-semibold small">Coupon Code</label>
                <input type="text" id="editCoupon" name="coupon_code"
                       class="form-control <?= !empty($errors['coupon_code']) ? 'is-invalid' : '' ?>"
                       value="<?= e((string) ($deal['coupon_code'] ?? '')) ?>" maxlength="60">
                <?php if (!empty($errors['coupon_code'])): ?><div class="field-error"><?= e($errors['coupon_code']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label for="editStore" class="form-label fw-semibold small">Store</label>
                <select id="editStore" name="store_id" class="form-select <?= !empty($errors['store_id']) ? 'is-invalid' : '' ?>">
                    <option value="">None</option>
                    <?php foreach ($stores as $st): ?>
                        <option value="<?= (int) $st['id'] ?>" <?= ((int) ($deal['store_id'] ?? 0) === (int) $st['id']) ? 'selected' : '' ?>>
                            <?= e($st['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['store_id'])): ?><div class="field-error"><?= e($errors['store_id']) ?></div><?php endif; ?>
            </div>

            <div class="col-md-4">
                <label for="editCat" class="form-label fw-semibold small">Category</label>
                <select id="editCat" name="category_id" class="form-select <?= !empty($errors['category_id']) ? 'is-invalid' : '' ?>">
                    <?php foreach ($categories as $ct): ?>
                        <option value="<?= (int) $ct['id'] ?>" <?= ((int) $deal['category_id'] === (int) $ct['id']) ? 'selected' : '' ?>>
                            <?= e($ct['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['category_id'])): ?><div class="field-error"><?= e($errors['category_id']) ?></div><?php endif; ?>
            </div>

            <div class="col-md-4">
                <label for="editExpiry" class="form-label fw-semibold small">Expiry Date</label>
                <input type="date" id="editExpiry" name="expires_at"
                       class="form-control <?= !empty($errors['expires_at']) ? 'is-invalid' : '' ?>"
                       value="<?= e($expDateVal) ?>">
                <?php if (!empty($errors['expires_at'])): ?><div class="field-error"><?= e($errors['expires_at']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label for="editStatus" class="form-label fw-semibold small">Status</label>
                <select id="editStatus" name="status" class="form-select <?= !empty($errors['status']) ? 'is-invalid' : '' ?>">
                    <?php foreach ($validStatuses as $st): ?>
                        <option value="<?= e($st) ?>" <?= ($deal['status'] === $st) ? 'selected' : '' ?>>
                            <?= e(ucfirst($st)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="editCountry" class="form-label fw-semibold small">Region &amp; Currency</label>
                <select id="editCountry" name="country" class="form-select">
                    <option value="IN" <?= $currEditCountry === 'IN' ? 'selected' : '' ?>>🇮🇳 India (INR)</option>
                    <option value="US" <?= $currEditCountry === 'US' ? 'selected' : '' ?>>🇺🇸 US (USD)</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="editSection" class="form-label fw-semibold small">Feed Tab</label>
                <?php $currSec = (string) ($deal['feed_section'] ?? 'new'); ?>
                <select id="editSection" name="feed_section" class="form-select">
                    <?php foreach ($validFeedSections as $fs): ?>
                        <option value="<?= e($fs) ?>" <?= ($currSec === $fs) ? 'selected' : '' ?>>
                            <?= e(feed_section_label($fs)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="editReason" class="form-label fw-semibold small">Reject Reason</label>
                <input type="text" id="editReason" name="reject_reason" class="form-control"
                       value="<?= e((string) ($deal['reject_reason'] ?? '')) ?>" maxlength="255">
            </div>
        </div>

        <?php
        $dealImages = get_deal_images($dealId, $deal['image'] ?? null);
        // Ensure legacy deals.image has a row id in deal_images if missing
        if (!empty($dealImages) && (int) $dealImages[0]['id'] === 0 && !empty($deal['image'])) {
            $pdo->prepare('INSERT INTO deal_images (deal_id, image_path, sort_order) VALUES (?, ?, 0)')
                ->execute([$dealId, (string) $deal['image']]);
            $dealImages = get_deal_images($dealId, $deal['image'] ?? null);
        }
        ?>
        <div class="mb-3">
            <label for="editImage" class="form-label fw-semibold small">
                Product Images Gallery (up to 6 images &middot; currently <?= count($dealImages) ?>/6)
            </label>

            <?php if (!empty($dealImages)): ?>
                <div class="row g-2 mb-3">
                    <?php foreach ($dealImages as $idx => $imgRow): ?>
                        <?php $imgId = (int) $imgRow['id']; ?>
                        <div class="col-6 col-sm-4 col-md-3">
                            <div class="border rounded-3 p-2 bg-light-subtle h-100 d-flex flex-column justify-content-between">
                                <div class="bg-white border rounded-2 d-flex align-items-center justify-content-center mb-2" style="height: 110px; padding: 4px;">
                                    <img src="<?= e(url((string) $imgRow['image_path'])) ?>"
                                         alt="Deal image <?= $idx + 1 ?>"
                                         style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                </div>
                                <div class="d-flex align-items-center justify-content-between gap-1 small">
                                    <label class="form-check form-check-inline m-0 d-flex align-items-center gap-1" style="cursor: pointer;">
                                        <input type="radio"
                                               class="form-check-input mt-0"
                                               name="cover_image_id"
                                               value="<?= $imgId ?>"
                                               <?= $idx === 0 ? 'checked' : '' ?>>
                                        <span class="<?= $idx === 0 ? 'fw-bold text-primary' : 'text-muted-custom' ?>">
                                            <?= $idx === 0 ? 'Cover' : 'Set Cover' ?>
                                        </span>
                                    </label>
                                    <label class="form-check form-check-inline m-0 d-flex align-items-center gap-1 text-danger" style="cursor: pointer;">
                                        <input type="checkbox"
                                               class="form-check-input mt-0"
                                               name="remove_image_ids[]"
                                               value="<?= $imgId ?>">
                                        <span>Del</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <input type="file"
                   id="editImage"
                   name="images[]"
                   accept="image/jpeg,image/png,image/webp"
                   multiple
                   class="form-control <?= !empty($errors['image']) ? 'is-invalid' : '' ?>">
            <div class="form-text">Select one or multiple images (JPG, PNG, WEBP, max 2 MB each) to add to the product gallery.</div>
            <?php if (!empty($errors['image'])): ?><div class="field-error"><?= e($errors['image']) ?></div><?php endif; ?>
        </div>

        <div class="mb-4">
            <label for="editDesc" class="form-label fw-semibold small">Description</label>
            <textarea id="editDesc" name="description" rows="4" maxlength="3000"
                      class="form-control <?= !empty($errors['description']) ? 'is-invalid' : '' ?>"><?= e((string) ($deal['description'] ?? '')) ?></textarea>
            <?php if (!empty($errors['description'])): ?><div class="field-error"><?= e($errors['description']) ?></div><?php endif; ?>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary-custom px-4">Save Changes</button>
            <a href="<?= e(deal_url((string) $deal['slug'], $currEditCountry)) ?>" target="_blank" class="btn btn-outline-secondary">Preview Deal</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
