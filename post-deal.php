<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$user = current_user();
if (!$user || ($user['status'] ?? '') === 'banned') {
    flash_set('error', 'Your account has been suspended.');
    redirect('');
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
$duplicateDeal = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        // Rate limit: max 10 deals per user/IP per hour
        if (is_action_rate_limited('deal_post', (int) $user['id'], 10)) {
            $errors['form'] = 'You can post a maximum of 10 deals per hour. Please try again later.';
        } else {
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
            $dealCountry = geo_normalize_country((string) ($_POST['country'] ?? geo_active_country()));

            // 1. Product URL validation & cleaning
            $cleanedUrl = '';
            if ($rawUrl === '' || mb_strlen($rawUrl, 'UTF-8') > 2000 || !is_http_url($rawUrl)) {
                $errors['url'] = 'Please enter a valid product link (https://..., max 2000 characters).';
            } elseif (is_shortener_url($rawUrl)) {
                $errors['url'] = 'Do not use shortened links; please paste the full product link.';
            } elseif (is_blocked_domain_url($rawUrl)) {
                $errors['url'] = 'This domain is not allowed on ' . setting('site_name', 'OfferDime') . '.';
            } else {
                $cleanedUrl = clean_deal_url($rawUrl);
                $dupStmt = $pdo->prepare(
                    'SELECT id, title, slug, status
                     FROM deals
                     WHERE (url = ? OR url LIKE ?) AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)
                     LIMIT 1'
                );
                $dupStmt->execute([$cleanedUrl, $cleanedUrl . '?%']);
                $dup = $dupStmt->fetch();
                if ($dup) {
                    $errors['url'] = 'This deal has already been posted recently.';
                    $duplicateDeal = $dup;
                }
            }

            // 2. Title (10-200 chars) + blocked words + 48h duplicate/similar title check
            $titleLen = mb_strlen($title, 'UTF-8');
            if ($titleLen < 10 || $titleLen > 200) {
                $errors['title'] = 'Title must be between 10 and 200 characters.';
            } elseif (($badTitleWord = find_blocked_word($title)) !== null) {
                $errors['title'] = 'Your title contains a restricted word or phrase.';
            } elseif (empty($errors['url']) && !$duplicateDeal && $titleLen >= 16) {
                $normTitle = preg_replace('/\s+/u', ' ', mb_strtolower($title, 'UTF-8')) ?? '';
                $titlePrefix = mb_substr($normTitle, 0, 36, 'UTF-8');
                $titleDupStmt = $pdo->prepare(
                    "SELECT id, title, slug, status
                     FROM deals
                     WHERE status IN ('approved', 'pending')
                       AND created_at >= DATE_SUB(NOW(), INTERVAL 48 HOUR)
                       AND (LOWER(TRIM(title)) = ? OR LEFT(LOWER(TRIM(title)), 36) = ?)
                     LIMIT 1"
                );
                $titleDupStmt->execute([$normTitle, $titlePrefix]);
                $titleDup = $titleDupStmt->fetch();
                if ($titleDup) {
                    $errors['title'] = 'A very similar deal was already posted in the last 48 hours. Please check the existing deal before posting.';
                    $duplicateDeal = $titleDup;
                }
            }

            // 3. Category
            if (!isset($catMap[$categoryId])) {
                $errors['category_id'] = 'Please select a category.';
            }
            $isFreebie = isset($catMap[$categoryId]) && ($catMap[$categoryId]['slug'] === 'freebies');

            // 4. Store (auto-detect fallback matching preferred region first)
            if ($storeId <= 0 && $cleanedUrl !== '') {
                $detected = detect_store_id($cleanedUrl, $stores, $dealCountry);
                if ($detected !== null) {
                    $storeId = $detected;
                }
            }
            if (!isset($storeMap[$storeId])) {
                $errors['store_id'] = 'Please select a store.';
            } else {
                $stCountry = strtoupper(trim((string) ($storeMap[$storeId]['country'] ?? '')));
                if (in_array($stCountry, ['IN', 'US'], true) && empty($_POST['country'])) {
                    $dealCountry = $stCountry;
                }
            }
            $dealCurrency = geo_currency_for_country($dealCountry);

            // 5. Price (required unless Freebies)
            $price = null;
            if ($priceRaw === '') {
                if (!$isFreebie) {
                    $errors['price'] = 'Please enter a deal price (0 or greater).';
                }
            } elseif (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
                $errors['price'] = 'Deal price must be 0 or greater.';
            } else {
                $price = round((float) $priceRaw, 2);
            }

            // 6. MRP (optional, >= price)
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

            // 7. Coupon code (optional, max 60 chars)
            if ($couponCode !== '' && mb_strlen($couponCode, 'UTF-8') > 60) {
                $errors['coupon_code'] = 'Coupon code cannot exceed 60 characters.';
            }

            // 8. Description (optional, max 3000 chars + blocked words check)
            if ($description !== '' && mb_strlen($description, 'UTF-8') > 3000) {
                $errors['description'] = 'Description cannot exceed 3000 characters.';
            } elseif ($description !== '' && find_blocked_word($description) !== null) {
                $errors['description'] = 'Description contains restricted words.';
            }
            if ($couponCode !== '' && find_blocked_word($couponCode) !== null) {
                $errors['coupon_code'] = 'Coupon code contains restricted words.';
            }

            // 9. Expiry date (optional, today or later)
            $expiresAt = null;
            if ($expiresRaw !== '') {
                $dt = DateTime::createFromFormat('Y-m-d', $expiresRaw);
                $todayStr = date('Y-m-d');
                if (!$dt || $dt->format('Y-m-d') !== $expiresRaw || $expiresRaw < $todayStr) {
                    $errors['expires_at'] = 'Expiry date must be today or in the future.';
                } else {
                    $expiresAt = $expiresRaw . ' 23:59:59';
                }
            }

            // 10. Multiple images upload (optional, up to 6 images)
            $uploadedImages = [];
            if (empty($errors)) {
                $filesInput = $_FILES['images'] ?? ($_FILES['image'] ?? []);
                if (!empty($filesInput)) {
                    $upload = handle_multi_image_upload($filesInput, 6);
                    if ($upload['error'] !== null) {
                        $errors['image'] = $upload['error'];
                    } else {
                        $uploadedImages = $upload['paths'];
                    }
                }
            }
            $imagePath = $uploadedImages[0] ?? null;

            // Save to DB (auto-approve trusted contributors when threshold met)
            if (empty($errors)) {
                $isTrustedPoster = is_trusted_deal_poster((int) $user['id']);
                $initialStatus = $isTrustedPoster ? 'approved' : 'pending';
                try {
                    $pdo->beginTransaction();

                    $tempSlug = 'pending-' . bin2hex(random_bytes(8));
                    $insert = $pdo->prepare(
                        'INSERT INTO deals
                         (user_id, category_id, store_id, title, slug, url, price, mrp, coupon_code, image, description, status, feed_section, country, currency, expires_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $insert->execute([
                        (int) $user['id'],
                        $categoryId,
                        $storeId,
                        $title,
                        $tempSlug,
                        $cleanedUrl,
                        $price,
                        $mrp,
                        $couponCode !== '' ? $couponCode : null,
                        $imagePath,
                        $description !== '' ? $description : null,
                        $initialStatus,
                        $feedSection,
                        $dealCountry,
                        $dealCurrency,
                        $expiresAt,
                    ]);

                    $dealId = (int) $pdo->lastInsertId();
                    $baseSlug = mb_substr(slugify($title), 0, 190, 'UTF-8');
                    $finalSlug = $baseSlug . '-' . $dealId;

                    $updSlug = $pdo->prepare('UPDATE deals SET slug = ? WHERE id = ?');
                    $updSlug->execute([$finalSlug, $dealId]);

                    if (!empty($uploadedImages)) {
                        $imgIns = $pdo->prepare(
                            'INSERT INTO deal_images (deal_id, image_path, sort_order) VALUES (?, ?, ?)'
                        );
                        foreach ($uploadedImages as $sortIdx => $imgPath) {
                            $imgIns->execute([$dealId, $imgPath, $sortIdx]);
                        }
                    }

                    $pdo->commit();
                    record_action_rate_hit('deal_post');
                    award_points(
                        (int) $user['id'],
                        10,
                        'New deal posted: ' . mb_substr($title, 0, 120, 'UTF-8'),
                        'deal_posted',
                        $dealId,
                        true
                    );

                    if ($isTrustedPoster) {
                        convert_deal_affiliate_url($dealId);
                        if ($dealCountry === 'IN') {
                            send_deal_to_telegram($dealId, 'approved');
                        }
                        if (function_exists('seo_indexnow_ping_deals')) {
                            seo_indexnow_ping_deals($pdo, [$dealId]);
                        }
                        flash_set('success', 'Deal published live immediately (Trusted Contributor)! You earned +10 points.');
                    } else {
                        if ($dealCountry === 'IN') {
                            send_deal_to_telegram($dealId, 'pending');
                        }
                        flash_set('success', 'Deal submitted for review! You earned +10 points.');
                    }
                    redirect('profile.php#my-deals');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    foreach ($uploadedImages as $upImg) {
                        delete_deal_image_file($upImg);
                    }
                    error_log('Post deal failed: ' . $e->getMessage());
                    $errors['form'] = 'Server error while saving the deal. Please try again.';
                }
            }
        }
    }
}

$storesJson = json_encode(
    array_map(
        static fn (array $s): array => [
            'id'     => (int) $s['id'],
            'domain' => strtolower(trim((string) $s['domain'])),
        ],
        $stores
    ),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$pageTitle = 'Post Deal';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row g-3 g-md-4 justify-content-center">
    <!-- Form Column -->
    <div class="col-lg-8">
        <div class="card p-3 p-md-4 mx-auto post-deal-card" style="max-width: 720px;">
            <h1 class="h4 fw-bold mb-1 post-deal-title">Post a New Deal</h1>
            <p class="small text-muted-custom mb-3 mb-md-4">
                Enter the product link and price details. Approved deals appear on the homepage.
            </p>

            <?php if (!empty($errors['form'])): ?>
                <div class="alert alert-danger py-2 small" role="alert">
                    <?= e($errors['form']) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('post-deal.php')) ?>" enctype="multipart/form-data" novalidate>
                <?= csrf_field() ?>
                <?php $selPostCountry = geo_normalize_country((string) old('country', geo_active_country())); ?>

                <!-- Target Region -->
                <div class="mb-3">
                    <label for="dealCountry" class="form-label fw-semibold small">
                        Region &amp; Currency <span class="text-danger">*</span>
                    </label>
                    <select id="dealCountry" name="country" class="form-select">
                        <option value="IN" <?= $selPostCountry === 'IN' ? 'selected' : '' ?>>🇮🇳 India (INR ₹)</option>
                        <option value="US" <?= $selPostCountry === 'US' ? 'selected' : '' ?>>🇺🇸 United States (USD $)</option>
                    </select>
                </div>

                <!-- Product Link -->
                <div class="mb-3">
                    <label for="dealUrl" class="form-label fw-semibold small">
                        Product Link <span class="text-danger">*</span>
                    </label>
                    <input type="url"
                           id="dealUrl"
                           name="url"
                           class="form-control <?= !empty($errors['url']) ? 'is-invalid' : '' ?>"
                           value="<?= e(old('url')) ?>"
                           placeholder="https://www.amazon.in/dp/..."
                           maxlength="2000">
                    <?php if (!empty($errors['url'])): ?>
                        <div class="field-error">
                            <?= e($errors['url']) ?>
                            <?php if ($duplicateDeal): ?>
                                &mdash; <a href="<?= e(deal_url((string) $duplicateDeal['slug'])) ?>" class="fw-semibold">View existing deal</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="form-text small">
                        Avoid shortened links (amzn.to, bit.ly, fkrt.it); paste the full store product URL.
                    </div>
                </div>

                <!-- Title -->
                <div class="mb-3">
                    <label for="dealTitle" class="form-label fw-semibold small">
                        Deal Title <span class="text-danger">*</span>
                    </label>
                    <input type="text"
                           id="dealTitle"
                           name="title"
                           class="form-control <?= !empty($errors['title']) ? 'is-invalid' : '' ?>"
                           value="<?= e(old('title')) ?>"
                           placeholder="e.g. boAt Airdopes 141 Bluetooth TWS Earbuds"
                           maxlength="200">
                    <?php if (!empty($errors['title'])): ?>
                        <div class="field-error"><?= e($errors['title']) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Price + Live % off + MRP -->
                <div class="row g-2 align-items-start mb-3">
                    <div class="col-6 col-sm-5 order-1">
                        <label for="dealPrice" class="form-label fw-semibold small">
                            Deal Price (<span id="dealCurrSym"><?= $selPostCountry === 'US' ? '$' : '&#8377;' ?></span>) <span class="text-danger" id="priceReqStar">*</span>
                        </label>
                        <input type="number"
                               step="0.01"
                               min="0"
                               id="dealPrice"
                               name="price"
                               class="form-control <?= !empty($errors['price']) ? 'is-invalid' : '' ?>"
                               value="<?= e(old('price')) ?>"
                               placeholder="899">
                        <?php if (!empty($errors['price'])): ?>
                            <div class="field-error"><?= e($errors['price']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-sm-2 order-3 order-sm-2 d-flex align-items-center justify-content-start justify-content-sm-center pt-1 pt-sm-4">
                        <span id="liveDiscountBadge" class="badge bg-success-subtle text-success border border-success-subtle d-none mt-sm-1">
                            0% off
                        </span>
                    </div>
                    <div class="col-6 col-sm-5 order-2 order-sm-3">
                        <label for="dealMrp" class="form-label fw-semibold small" id="dealMrpLabel"><?= $selPostCountry === 'US' ? 'Reg. Price ($)' : 'MRP (&#8377;)' ?></label>
                        <input type="number"
                               step="0.01"
                               min="0"
                               id="dealMrp"
                               name="mrp"
                               class="form-control <?= !empty($errors['mrp']) ? 'is-invalid' : '' ?>"
                               value="<?= e(old('mrp')) ?>"
                               placeholder="2990">
                        <?php if (!empty($errors['mrp'])): ?>
                            <div class="field-error"><?= e($errors['mrp']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Store & Category -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="dealStore" class="form-label fw-semibold small">
                            Store <span class="text-danger">*</span>
                        </label>
                        <select id="dealStore"
                                name="store_id"
                                class="form-select <?= !empty($errors['store_id']) ? 'is-invalid' : '' ?>">
                            <option value="">Select store...</option>
                            <?php foreach ($stores as $st): ?>
                                <option value="<?= (int) $st['id'] ?>" <?= ((string) old('store_id') === (string) $st['id']) ? 'selected' : '' ?>>
                                    <?= e($st['name']) ?> (<?= e($st['domain']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['store_id'])): ?>
                            <div class="field-error"><?= e($errors['store_id']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <label for="dealCategory" class="form-label fw-semibold small">
                            Category <span class="text-danger">*</span>
                        </label>
                        <select id="dealCategory"
                                name="category_id"
                                class="form-select <?= !empty($errors['category_id']) ? 'is-invalid' : '' ?>">
                            <option value="">Select category...</option>
                            <?php foreach ($categories as $ct): ?>
                                <option value="<?= (int) $ct['id'] ?>"
                                        data-slug="<?= e($ct['slug']) ?>"
                                        <?= ((string) old('category_id') === (string) $ct['id']) ? 'selected' : '' ?>>
                                    <?= e($ct['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['category_id'])): ?>
                            <div class="field-error"><?= e($errors['category_id']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Website Feed Section (Hot / New / Trending) -->
                <div class="mb-3">
                    <label for="dealFeedSection" class="form-label fw-semibold small">
                        Deal Placement Tab <span class="text-danger">*</span>
                    </label>
                    <?php $selFeedSec = old('feed_section', 'new'); ?>
                    <div class="row g-2 post-deal-placement-row">
                        <?php
                        $secChoices = [
                            'hot'      => ['label' => 'Top Brand', 'desc' => 'Amazon, Flipkart, Myntra & Top Brands'],
                            'new'      => ['label' => 'New',       'desc' => 'Fresh & newly posted offers'],
                            'trending' => ['label' => 'Trending',  'desc' => 'Popular & fast-moving deals'],
                        ];
                        foreach ($secChoices as $sKey => $sMeta):
                        ?>
                            <div class="col-4">
                                <label class="card post-deal-placement-card p-2 px-2 px-sm-3 h-100 d-flex flex-column flex-sm-row align-items-center text-center text-sm-start gap-1 gap-sm-2 mb-0" style="cursor: pointer;">
                                    <input type="radio"
                                           class="form-check-input mt-0 flex-shrink-0"
                                           name="feed_section"
                                           value="<?= e($sKey) ?>"
                                           <?= $selFeedSec === $sKey ? 'checked' : '' ?>>
                                    <span class="min-w-0">
                                        <strong class="post-deal-placement-label d-block"><?= e($sMeta['label']) ?></strong>
                                        <span class="text-muted-custom d-none d-sm-block" style="font-size: 0.72rem;"><?= e($sMeta['desc']) ?></span>
                                    </span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Coupon Code & Expiry Date -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="dealCoupon" class="form-label fw-semibold small">Coupon Code (optional)</label>
                        <input type="text"
                               id="dealCoupon"
                               name="coupon_code"
                               class="form-control <?= !empty($errors['coupon_code']) ? 'is-invalid' : '' ?>"
                               value="<?= e(old('coupon_code')) ?>"
                               placeholder="e.g. SAVE200"
                               maxlength="60">
                        <?php if (!empty($errors['coupon_code'])): ?>
                            <div class="field-error"><?= e($errors['coupon_code']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <label for="dealExpiry" class="form-label fw-semibold small">Expiry Date (optional)</label>
                        <input type="date"
                               id="dealExpiry"
                               name="expires_at"
                               min="<?= e(date('Y-m-d')) ?>"
                               class="form-control <?= !empty($errors['expires_at']) ? 'is-invalid' : '' ?>"
                               value="<?= e(old('expires_at')) ?>">
                        <?php if (!empty($errors['expires_at'])): ?>
                            <div class="field-error"><?= e($errors['expires_at']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Multi-Image Drag-Drop Upload -->
                <div class="mb-3">
                    <label for="dealImage" class="form-label fw-semibold small">
                        Product Images (optional, up to 6 images &middot; max 2 MB each)
                    </label>
                    <div id="imageDropZone" class="image-drop-zone p-3 text-center <?= !empty($errors['image']) ? 'border-danger' : '' ?>">
                        <input type="file"
                               id="dealImage"
                               name="images[]"
                               accept="image/jpeg,image/png,image/webp"
                               multiple
                               class="d-none">
                        <div id="imageDropPrompt">
                            <p class="small mb-2 text-muted-custom">
                                Drag &amp; drop up to 6 product images here or choose files (JPG, PNG, WEBP)
                            </p>
                            <button type="button" id="chooseImageBtn" class="btn btn-outline-secondary btn-sm">
                                Choose Images
                            </button>
                        </div>
                        <div id="imagePreviewWrap" class="d-none">
                            <div id="imagePreviewList" class="d-flex flex-wrap justify-content-center gap-2 mb-3"></div>
                            <div class="d-flex flex-wrap justify-content-center gap-2">
                                <button type="button" id="addMoreImagesBtn" class="btn btn-outline-secondary btn-sm">
                                    + Add More Images
                                </button>
                                <button type="button" id="removeImageBtn" class="btn btn-outline-danger btn-sm">
                                    Clear All
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php if (!empty($errors['image'])): ?>
                        <div class="field-error"><?= e($errors['image']) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Description -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="dealDesc" class="form-label fw-semibold small mb-0">
                            Description (optional)
                        </label>
                        <span id="descCounter" class="small text-muted-custom">0 / 3000</span>
                    </div>
                    <textarea id="dealDesc"
                              name="description"
                              rows="4"
                              maxlength="3000"
                              class="form-control <?= !empty($errors['description']) ? 'is-invalid' : '' ?>"
                              placeholder="Explain how to get the deal, bank offers, or extra notes..."><?= e(old('description')) ?></textarea>
                    <?php if (!empty($errors['description'])): ?>
                        <div class="field-error"><?= e($errors['description']) ?></div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary-custom w-100 py-2">
                    Submit Deal
                </button>
            </form>
        </div>
    </div>

    <!-- Desktop Guide Sidebar -->
    <div class="col-lg-4 d-none d-lg-block">
        <div class="sidebar-card p-4">
            <h2 class="h6 fw-bold mb-3">Tips for Posting a Great Deal</h2>
            <ul class="small text-muted-custom ps-3 mb-0">
                <li class="mb-2"><strong>Clear title:</strong> Include the brand, product name, and key specification.</li>
                <li class="mb-2"><strong>Accurate pricing:</strong> Enter the final deal price and MRP so the discount % is accurate.</li>
                <li class="mb-2"><strong>Expiry date:</strong> Add the offer end date if it is a limited-time sale.</li>
                <li><strong>Clean URL:</strong> Paste the direct store product link without personal affiliate tags.</li>
            </ul>
        </div>
    </div>
</div>

<script>
    window.DEAL_STORES = <?= $storesJson ?>;
    document.addEventListener('DOMContentLoaded', function () {
        const sel = document.getElementById('dealCountry');
        const sym = document.getElementById('dealCurrSym');
        const mrp = document.getElementById('dealMrpLabel');
        if (sel && sym && mrp) {
            sel.addEventListener('change', function () {
                const isUs = sel.value === 'US';
                sym.textContent = isUs ? '$' : '₹';
                mrp.textContent = isUs ? 'Reg. Price ($)' : 'MRP (₹)';
            });
        }
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
