<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('settings');

$validTabs = ['general', 'cuelinks', 'us', 'moderation', 'ads', 'seo', 'telegram', 'google', 'smtp'];
$activeTab = trim((string) ($_GET['tab'] ?? 'general'));
if (!in_array($activeTab, $validTabs, true)) {
    $activeTab = 'general';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postTab = trim((string) ($_POST['active_tab'] ?? 'general'));
    if (!in_array($postTab, $validTabs, true)) {
        $postTab = 'general';
    }
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/settings.php?tab=' . urlencode($postTab));
    }

    if (($_POST['action'] ?? '') === 'download_backup') {
        require_once __DIR__ . '/../includes/backup.php';
        $sqlDump = generate_database_sql_dump($pdo);
        log_admin_action('download_backup', 'database', null, 'Downloaded manual SQL backup (' . strlen($sqlDump) . ' bytes)');
        $filename = 'offerdime_backup_' . date('Y-m-d_H-i-s') . '.sql';
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($sqlDump));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo $sqlDump;
        exit;
    }

    $siteName          = trim((string) ($_POST['site_name'] ?? ''));
    $contactEmail      = mb_strtolower(trim((string) ($_POST['contact_email'] ?? '')), 'UTF-8');
    $contactPhone      = trim((string) ($_POST['contact_phone'] ?? ''));
    $businessStreet    = trim((string) ($_POST['business_street'] ?? ''));
    $businessCity      = trim((string) ($_POST['business_city'] ?? ''));
    $businessRegion    = trim((string) ($_POST['business_region'] ?? ''));
    $businessPostal    = trim((string) ($_POST['business_postal_code'] ?? ''));
    $businessCountry   = strtoupper(trim((string) ($_POST['business_country'] ?? '')));
    if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        $contactEmail = trim(setting('contact_email', ''));
    }
    $amazonTag         = trim((string) ($_POST['amazon_tag'] ?? ''));
    if ($amazonTag !== '' && str_contains($amazonTag, '@')) {
        $amazonTag = trim(setting('amazon_tag'));
        if (str_contains($amazonTag, '@')) {
            $amazonTag = '';
        }
    }
    $amazonUsTag       = trim((string) ($_POST['amazon_us_tag'] ?? ''));
    $usAutoRedirect    = (($_POST['us_auto_redirect'] ?? '') === '1') ? '1' : '0';
    $usAutoEnabled     = (($_POST['us_auto_enabled'] ?? '') === '1') ? '1' : '0';
    $usBrandsRaw       = trim((string) ($_POST['us_rot_brands_per_tick'] ?? '5'));
    $usRotBrandsPerTick = ctype_digit($usBrandsRaw) ? (string) max(1, min(10, (int) $usBrandsRaw)) : '5';
    $usBatchRaw        = trim((string) ($_POST['us_rot_batch_limit'] ?? '2'));
    $usRotBatchLimit   = ctype_digit($usBatchRaw) ? (string) max(1, min(10, (int) $usBatchRaw)) : '2';
    $cuelinksId        = trim((string) ($_POST['cuelinks_id'] ?? ''));
    $cuelinksApiKey    = trim((string) ($_POST['cuelinks_api_key'] ?? ''));
    $cuelinksAutoConv  = (($_POST['cuelinks_auto_convert'] ?? '') === '1') ? '1' : '0';
    $cuelinksJsEnabled = (($_POST['cuelinks_js_enabled'] ?? '') === '1') ? '1' : '0';
    $cuelinksAutoRotEnabled = (($_POST['cuelinks_auto_enabled'] ?? '') === '1') ? '1' : '0';
    $cuelinksRotBrandsRaw   = trim((string) ($_POST['cuelinks_rot_brands_per_tick'] ?? '3'));
    $cuelinksRotBrandsPerTick = ctype_digit($cuelinksRotBrandsRaw) ? (string) max(1, min(5, (int) $cuelinksRotBrandsRaw)) : '3';
    $cuelinksRotBatchRaw    = trim((string) ($_POST['cuelinks_rot_batch_limit'] ?? '2'));
    $cuelinksRotBatchLim    = ctype_digit($cuelinksRotBatchRaw) ? (string) max(1, min(15, (int) $cuelinksRotBatchRaw)) : '2';
    $cuelinksImpMode   = trim((string) ($_POST['cuelinks_import_mode'] ?? 'approved'));
    if (!in_array($cuelinksImpMode, ['pending', 'approved'], true)) {
        $cuelinksImpMode = 'approved';
    }
    $cuelinksLimitRaw  = trim((string) ($_POST['cuelinks_import_limit'] ?? '10'));
    $cuelinksImpLimit  = ctype_digit($cuelinksLimitRaw) ? (string) max(1, min(30, (int) $cuelinksLimitRaw)) : '10';
    $rawCueCats        = is_array($_POST['cuelinks_category_ids'] ?? null) ? $_POST['cuelinks_category_ids'] : [];
    $cueCatIdsClean    = array_values(array_unique(array_filter(array_map('strval', $rawCueCats), 'ctype_digit')));
    $cuelinksCatIds    = implode(',', $cueCatIdsClean);
    $cuelinksBrandQ    = trim((string) ($_POST['cuelinks_brand_query'] ?? ''));
    $cuelinksProdOnly  = (($_POST['cuelinks_product_deals_only'] ?? '') === '1') ? '1' : '0';
    $cuelinksMetaTag   = trim((string) ($_POST['cuelinks_verification_meta'] ?? ''));
    $adsCode           = trim((string) ($_POST['ads_code'] ?? ''));
    $gscRaw            = trim((string) ($_POST['google_search_console'] ?? ''));
    $gaRaw             = trim((string) ($_POST['google_analytics_id'] ?? ''));
    $telegramBotToken       = trim((string) ($_POST['telegram_bot_token'] ?? ''));
    $telegramChannelId      = trim((string) ($_POST['telegram_channel_id'] ?? ''));
    $telegramAutoMode       = trim((string) ($_POST['telegram_auto_mode'] ?? 'approved'));
    $telegramIngestEnabled  = (($_POST['telegram_ingest_enabled'] ?? '') === '1') ? '1' : '0';
    $telegramIngestBotToken = trim((string) ($_POST['telegram_ingest_bot_token'] ?? ''));
    $telegramIngestChannel  = trim((string) ($_POST['telegram_ingest_channel_id'] ?? ''));
    $telegramIngestMode     = trim((string) ($_POST['telegram_ingest_mode'] ?? 'pending'));
    $telegramIngestSecret   = trim((string) ($_POST['telegram_ingest_secret'] ?? ''));
    $telegramWebhookRaw     = trim((string) ($_POST['telegram_ingest_webhook_url'] ?? ''));
    $telegramWebhookUrl     = $telegramWebhookRaw !== ''
        ? normalize_production_domain_url($telegramWebhookRaw, 'telegram-webhook.php')
        : production_url('telegram-webhook.php');
    if (!in_array($telegramIngestMode, ['pending', 'approved'], true)) {
        $telegramIngestMode = 'pending';
    }
    if ($telegramIngestSecret === '') {
        $telegramIngestSecret = setting('telegram_ingest_secret');
        if ($telegramIngestSecret === '') {
            $telegramIngestSecret = bin2hex(random_bytes(16));
        }
    }
    $effectiveIngestToken = $telegramIngestBotToken !== '' ? $telegramIngestBotToken : $telegramBotToken;
    $effectiveWebhookUrl  = $telegramWebhookUrl;
    $googleClientId     = trim((string) ($_POST['google_client_id'] ?? ''));
    $googleClientSecret = trim((string) ($_POST['google_client_secret'] ?? ''));
    $smtpHost           = trim((string) ($_POST['smtp_host'] ?? 'smtp.gmail.com'));
    $smtpPort           = trim((string) ($_POST['smtp_port'] ?? '587'));
    $smtpUser           = trim((string) ($_POST['smtp_user'] ?? ''));
    $smtpPass           = trim((string) ($_POST['smtp_pass'] ?? ''));
    $smtpFromName       = trim((string) ($_POST['smtp_from_name'] ?? 'OfferDime'));
    $blockedWords       = trim((string) ($_POST['blocked_words'] ?? ''));
    $blockedDomains     = trim((string) ($_POST['blocked_domains'] ?? ''));
    $trustedRaw         = trim((string) ($_POST['trusted_auto_approve_threshold'] ?? '5'));
    $trustedThreshold   = ctype_digit($trustedRaw) ? (string) max(0, min(100, (int) $trustedRaw)) : '5';
    $emailVerifyReg     = (($_POST['email_verify_on_register'] ?? '') === '1') ? '1' : '0';
    if (!in_array($telegramAutoMode, ['approved', 'pending', 'both', 'off'], true)) {
        $telegramAutoMode = 'approved';
    }
    if ($smtpHost === '' || preg_match('/^[a-z0-9.-]+$/i', $smtpHost) !== 1) {
        $smtpHost = 'smtp.gmail.com';
    }
    if (!ctype_digit($smtpPort) || (int) $smtpPort <= 0) {
        $smtpPort = '587';
    }

    if ($siteName === '') {
        $siteName = 'DealSite';
    }

    $upsert = $pdo->prepare(
        'INSERT INTO settings (`key`, `value`) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
    );

    $pairs = [
        'site_name'                      => $siteName,
        'contact_email'                  => $contactEmail,
        'contact_phone'                  => $contactPhone,
        'business_street'                => $businessStreet,
        'business_city'                  => $businessCity,
        'business_region'                => $businessRegion,
        'business_postal_code'           => $businessPostal,
        'business_country'               => $businessCountry,
        'amazon_tag'                     => $amazonTag,
        'amazon_us_tag'                  => $amazonUsTag,
        'us_auto_redirect'               => $usAutoRedirect,
        'us_auto_enabled'                => $usAutoEnabled,
        'us_rot_brands_per_tick'         => $usRotBrandsPerTick,
        'us_rot_batch_limit'             => $usRotBatchLimit,
        'cuelinks_id'                    => $cuelinksId,
        'cuelinks_pub_id'                => $cuelinksId,
        'cuelinks_api_key'               => $cuelinksApiKey,
        'cuelinks_auto_convert'          => $cuelinksAutoConv,
        'cuelinks_js_enabled'            => $cuelinksJsEnabled,
        'cuelinks_auto_enabled'          => $cuelinksAutoRotEnabled,
        'cuelinks_rot_brands_per_tick'   => $cuelinksRotBrandsPerTick,
        'cuelinks_rot_batch_limit'       => $cuelinksRotBatchLim,
        'cuelinks_import_mode'           => $cuelinksImpMode,
        'cuelinks_import_limit'          => $cuelinksImpLimit,
        'cuelinks_category_ids'          => $cuelinksCatIds,
        'cuelinks_brand_query'           => $cuelinksBrandQ,
        'cuelinks_product_deals_only'    => $cuelinksProdOnly,
        'cuelinks_verification_meta'     => $cuelinksMetaTag,
        'ads_code'                       => $adsCode,
        'google_search_console'          => $gscRaw,
        'google_analytics_id'            => $gaRaw,
        'telegram_bot_token'             => $telegramBotToken,
        'telegram_channel_id'            => $telegramChannelId,
        'telegram_auto_mode'             => $telegramAutoMode,
        'telegram_ingest_enabled'        => $telegramIngestEnabled,
        'telegram_ingest_bot_token'      => $telegramIngestBotToken,
        'telegram_ingest_channel_id'     => $telegramIngestChannel,
        'telegram_ingest_mode'           => $telegramIngestMode,
        'telegram_ingest_secret'         => $telegramIngestSecret,
        'telegram_ingest_webhook_url'    => $telegramWebhookUrl,
        'google_client_id'               => $googleClientId,
        'google_client_secret'           => $googleClientSecret,
        'smtp_host'                      => $smtpHost,
        'smtp_port'                      => $smtpPort,
        'smtp_user'                      => $smtpUser,
        'smtp_pass'                      => $smtpPass,
        'smtp_from_name'                 => $smtpFromName !== '' ? $smtpFromName : $siteName,
        'blocked_words'                  => $blockedWords,
        'blocked_domains'                => $blockedDomains,
        'trusted_auto_approve_threshold' => $trustedThreshold,
        'email_verify_on_register'       => $emailVerifyReg,
    ];

    foreach ($pairs as $k => $v) {
        $upsert->execute([$k, $v]);
    }
    setting_reset_cache();
    log_admin_action('update_settings', 'settings', null, 'Saved settings (tab=' . $postTab . ', action=' . ($_POST['action'] ?? 'save') . ')');

    if (($_POST['action'] ?? '') === 'test_cuelinks') {
        $probe = cuelinks_convert_url('https://www.flipkart.com/', $cuelinksApiKey, $cuelinksId);
        if (!empty($probe['ok']) && str_contains((string) ($probe['tracking_url'] ?? ''), 'linksredirect.com')) {
            log_admin_action('test_cuelinks', 'settings', null, 'Verified Cuelinks API connection (cid=' . $cuelinksId . ')');
            flash_set('success', 'Cuelinks API v3 Connected! Sample converted link: ' . $probe['tracking_url']);
        } else {
            flash_set('error', 'Cuelinks API test failed: ' . ($probe['error'] ?? 'Check your API Key & Channel ID.'));
        }
        redirect('admin/settings.php?tab=cuelinks');
    }

    if (($_POST['action'] ?? '') === 'run_us_sync_now') {
        @set_time_limit(120);
        $usRes = us_deals_run_rotation_sync($pdo, true);
        if (!empty($usRes['ok'])) {
            $usMsg = sprintf(
                'US 8-Min Sync #%d/%d (%s): Imported %d US deal(s), checked %d slots. Never sent to India Telegram.',
                (int) ($usRes['slot'] ?? 0),
                (int) ($usRes['total_slots'] ?? 0),
                (string) ($usRes['brand'] ?? 'US Brands'),
                (int) ($usRes['imported'] ?? 0),
                (int) ($usRes['checked'] ?? 0)
            );
            log_admin_action('run_us_deals_sync', 'deal', null, $usMsg);
            flash_set('success', $usMsg);
        } else {
            flash_set('error', 'US Deals sync failed: ' . ($usRes['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'seed_us_brands') {
        @set_time_limit(180);
        $seedRes = us_seed_top_brands_and_logos($pdo, true);
        $seedMsg = sprintf(
            'Top 100 US Brands synced: %d new store(s) added, %d logo(s) updated, %d legacy 9to5toys deal(s) removed.',
            (int) ($seedRes['seeded'] ?? 0),
            (int) ($seedRes['logos_updated'] ?? 0),
            (int) ($seedRes['removed_9to5toys'] ?? 0)
        );
        log_admin_action('seed_us_top_brands', 'store', null, $seedMsg);
        flash_set('success', $seedMsg);
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'check_cuelinks_brands') {
        if ($cuelinksApiKey === '') {
            flash_set('error', 'Please enter your Cuelinks API v3 Key first.');
        } else {
            $_SESSION['cuelinks_brand_report'] = cuelinks_check_major_brands($cuelinksApiKey);
            flash_set('success', 'Brand approval status fetched live from Cuelinks! See the table below.');
        }
        redirect('admin/settings.php?tab=cuelinks');
    }

    if (($_POST['action'] ?? '') === 'run_us_sync_now') {
        @set_time_limit(120);
        $usRes = us_deals_run_rotation_sync($pdo, true);
        if (!empty($usRes['ok'])) {
            $usMsg = sprintf(
                'US 8-Min Sync #%d/%d (%s): Imported %d US deal(s), checked %d slots. Never sent to India Telegram.',
                (int) ($usRes['slot'] ?? 0),
                (int) ($usRes['total_slots'] ?? 0),
                (string) ($usRes['brand'] ?? 'US Brands'),
                (int) ($usRes['imported'] ?? 0),
                (int) ($usRes['checked'] ?? 0)
            );
            log_admin_action('run_us_deals_sync', 'deal', null, $usMsg);
            flash_set('success', $usMsg);
        } else {
            flash_set('error', 'US Deals sync failed: ' . ($usRes['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'seed_us_brands') {
        @set_time_limit(180);
        $seedRes = us_seed_top_brands_and_logos($pdo, true);
        $seedMsg = sprintf(
            'Top 100 US Brands synced: %d new store(s) added, %d logo(s) updated, %d legacy 9to5toys deal(s) removed.',
            (int) ($seedRes['seeded'] ?? 0),
            (int) ($seedRes['logos_updated'] ?? 0),
            (int) ($seedRes['removed_9to5toys'] ?? 0)
        );
        log_admin_action('seed_us_top_brands', 'store', null, $seedMsg);
        flash_set('success', $seedMsg);
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'sync_cuelinks_offers') {
        @set_time_limit(180);
        $syncRes = cuelinks_sync_offers($pdo, (int) $cuelinksImpLimit, $cuelinksImpMode, $cueCatIdsClean, $cuelinksBrandQ);
        if (!empty($syncRes['ok'])) {
            $catSummary = '';
            if (!empty($syncRes['by_category']) && is_array($syncRes['by_category'])) {
                $parts = [];
                foreach ($syncRes['by_category'] as $cn => $cnt) {
                    $parts[] = $cn . ': ' . $cnt;
                }
                $catSummary = ' [' . implode(', ', $parts) . ']';
            }
            $skipReasons = [];
            if (!empty($syncRes['skipped_duplicate'])) {
                $skipReasons[] = 'Already in DB: ' . (int) $syncRes['skipped_duplicate'];
            }
            if (!empty($syncRes['skipped_inactive'])) {
                $skipReasons[] = 'Inactive/Bad URL: ' . (int) $syncRes['skipped_inactive'];
            }
            if (!empty($syncRes['skipped_blocked'])) {
                $skipReasons[] = 'Blocked: ' . (int) $syncRes['skipped_blocked'];
            }
            $skipDetail = !empty($skipReasons) ? ' (' . implode(', ', $skipReasons) . ')' : '';
            log_admin_action('sync_cuelinks_offers', 'deal', null, 'Imported ' . $syncRes['imported'] . ', skipped ' . $syncRes['skipped'] . $skipDetail . ' (mode=' . $cuelinksImpMode . ')' . $catSummary);
            flash_set('success', 'Cuelinks Sync complete! Imported ' . $syncRes['imported'] . ' offer(s), skipped ' . $syncRes['skipped'] . $skipDetail . ' (mode: ' . ucfirst($cuelinksImpMode) . ')' . $catSummary . '.');
        } else {
            flash_set('error', 'Cuelinks Sync failed: ' . ($syncRes['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=cuelinks');
    }

    if (($_POST['action'] ?? '') === 'run_us_sync_now') {
        @set_time_limit(120);
        $usRes = us_deals_run_rotation_sync($pdo, true);
        if (!empty($usRes['ok'])) {
            $usMsg = sprintf(
                'US 8-Min Sync #%d/%d (%s): Imported %d US deal(s), checked %d slots. Never sent to India Telegram.',
                (int) ($usRes['slot'] ?? 0),
                (int) ($usRes['total_slots'] ?? 0),
                (string) ($usRes['brand'] ?? 'US Brands'),
                (int) ($usRes['imported'] ?? 0),
                (int) ($usRes['checked'] ?? 0)
            );
            log_admin_action('run_us_deals_sync', 'deal', null, $usMsg);
            flash_set('success', $usMsg);
        } else {
            flash_set('error', 'US Deals sync failed: ' . ($usRes['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'seed_us_brands') {
        @set_time_limit(180);
        $seedRes = us_seed_top_brands_and_logos($pdo, true);
        $seedMsg = sprintf(
            'Top 100 US Brands synced: %d new store(s) added, %d logo(s) updated, %d legacy 9to5toys deal(s) removed.',
            (int) ($seedRes['seeded'] ?? 0),
            (int) ($seedRes['logos_updated'] ?? 0),
            (int) ($seedRes['removed_9to5toys'] ?? 0)
        );
        log_admin_action('seed_us_top_brands', 'store', null, $seedMsg);
        flash_set('success', $seedMsg);
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'run_rotation_now') {
        @set_time_limit(120);
        $rotRes = cuelinks_run_brand_rotation_sync($pdo, true);
        if (!empty($rotRes['ok'])) {
            $rotMsg = sprintf(
                'Auto Brand Sync #%d/%d (%s): Imported %d deal(s), %d Telegram posted, %d skipped.',
                (int) ($rotRes['slot'] ?? 0),
                (int) ($rotRes['total_slots'] ?? 0),
                (string) ($rotRes['brand'] ?? 'Brand'),
                (int) ($rotRes['imported'] ?? 0),
                (int) ($rotRes['telegram_posted'] ?? 0),
                (int) ($rotRes['skipped_deals'] ?? 0)
            );
            log_admin_action('run_brand_rotation_now', 'deal', null, $rotMsg);
            flash_set('success', $rotMsg);
        } else {
            flash_set('error', 'Brand rotation sync failed: ' . ($rotRes['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=cuelinks');
    }

    if (($_POST['action'] ?? '') === 'run_us_sync_now') {
        @set_time_limit(120);
        $usRes = us_deals_run_rotation_sync($pdo, true);
        if (!empty($usRes['ok'])) {
            $usMsg = sprintf(
                'US 8-Min Sync #%d/%d (%s): Imported %d US deal(s), checked %d slots. Never sent to India Telegram.',
                (int) ($usRes['slot'] ?? 0),
                (int) ($usRes['total_slots'] ?? 0),
                (string) ($usRes['brand'] ?? 'US Brands'),
                (int) ($usRes['imported'] ?? 0),
                (int) ($usRes['checked'] ?? 0)
            );
            log_admin_action('run_us_deals_sync', 'deal', null, $usMsg);
            flash_set('success', $usMsg);
        } else {
            flash_set('error', 'US Deals sync failed: ' . ($usRes['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'seed_us_brands') {
        @set_time_limit(180);
        $seedRes = us_seed_top_brands_and_logos($pdo, true);
        $seedMsg = sprintf(
            'Top 100 US Brands synced: %d new store(s) added, %d logo(s) updated, %d legacy 9to5toys deal(s) removed.',
            (int) ($seedRes['seeded'] ?? 0),
            (int) ($seedRes['logos_updated'] ?? 0),
            (int) ($seedRes['removed_9to5toys'] ?? 0)
        );
        log_admin_action('seed_us_top_brands', 'store', null, $seedMsg);
        flash_set('success', $seedMsg);
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'sync_cuelinks_all') {
        @set_time_limit(180);
        $syncRes = cuelinks_sync_all_catalog($pdo, 15, 100, false, $cuelinksImpMode);
        if (!empty($syncRes['ok'])) {
            log_admin_action('sync_cuelinks_all', 'deal', null, 'Full catalog imported ' . $syncRes['imported'] . ', skipped ' . $syncRes['skipped'] . ' across ' . ($syncRes['pages'] ?? 0) . ' page(s)');
            flash_set('success', 'Full Cuelinks Catalog Sync complete! Imported ' . $syncRes['imported'] . ' offers across ' . ($syncRes['pages'] ?? 0) . ' pages (skipped ' . $syncRes['skipped'] . ' duplicates). Telegram not flooded during bulk import.');
        } else {
            flash_set('error', 'Full catalog sync failed: ' . ($syncRes['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=cuelinks');
    }

    if (($_POST['action'] ?? '') === 'run_us_sync_now') {
        @set_time_limit(120);
        $usRes = us_deals_run_rotation_sync($pdo, true);
        if (!empty($usRes['ok'])) {
            $usMsg = sprintf(
                'US 8-Min Sync #%d/%d (%s): Imported %d US deal(s), checked %d slots. Never sent to India Telegram.',
                (int) ($usRes['slot'] ?? 0),
                (int) ($usRes['total_slots'] ?? 0),
                (string) ($usRes['brand'] ?? 'US Brands'),
                (int) ($usRes['imported'] ?? 0),
                (int) ($usRes['checked'] ?? 0)
            );
            log_admin_action('run_us_deals_sync', 'deal', null, $usMsg);
            flash_set('success', $usMsg);
        } else {
            flash_set('error', 'US Deals sync failed: ' . ($usRes['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'seed_us_brands') {
        @set_time_limit(180);
        $seedRes = us_seed_top_brands_and_logos($pdo, true);
        $seedMsg = sprintf(
            'Top 100 US Brands synced: %d new store(s) added, %d logo(s) updated, %d legacy 9to5toys deal(s) removed.',
            (int) ($seedRes['seeded'] ?? 0),
            (int) ($seedRes['logos_updated'] ?? 0),
            (int) ($seedRes['removed_9to5toys'] ?? 0)
        );
        log_admin_action('seed_us_top_brands', 'store', null, $seedMsg);
        flash_set('success', $seedMsg);
        redirect('admin/settings.php?tab=us');
    }

    if (($_POST['action'] ?? '') === 'test_telegram') {
        $testMsg = "✅ <b>" . htmlspecialchars($siteName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . " Telegram Connected!</b>\n"
            . "Your deals will now auto-post to this channel based on your Admin settings.";
        $res = telegram_send_raw($telegramBotToken, $telegramChannelId, $testMsg);
        if (!empty($res['ok'])) {
            flash_set('success', 'Settings saved and test message sent to Telegram channel!');
        } else {
            flash_set('error', 'Settings saved, but Telegram test failed: ' . ($res['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=telegram');
    }

    if (($_POST['action'] ?? '') === 'activate_tg_webhook') {
        if ($effectiveIngestToken === '') {
            flash_set('error', 'Please enter a Bot Token before activating the webhook.');
        } else {
            $res = telegram_set_webhook($effectiveIngestToken, $effectiveWebhookUrl, $telegramIngestSecret);
            if (!empty($res['ok'])) {
                $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
                    ->execute(['telegram_ingest_enabled', '1']);
                log_admin_action('activate_telegram_webhook', 'settings', null, 'Activated webhook: ' . $effectiveWebhookUrl);
                flash_set('success', 'Telegram Webhook activated! Incoming posts will now arrive at ' . $effectiveWebhookUrl);
            } else {
                flash_set('error', 'Webhook activation failed: ' . ($res['error'] ?? 'Unknown error'));
            }
        }
        redirect('admin/settings.php?tab=telegram');
    }

    if (($_POST['action'] ?? '') === 'check_tg_webhook') {
        if ($effectiveIngestToken === '') {
            flash_set('error', 'Please enter a Bot Token first.');
        } else {
            $res = telegram_get_webhook_info($effectiveIngestToken);
            if (!empty($res['ok'])) {
                $info = $res['result'];
                $liveUrl = trim((string) ($info['url'] ?? ''));
                $pendingCnt = (int) ($info['pending_update_count'] ?? 0);
                $lastErr = trim((string) ($info['last_error_message'] ?? ''));
                if ($liveUrl === '') {
                    flash_set('error', 'No Webhook is currently set on Telegram for this bot. Pending updates: ' . $pendingCnt);
                } else {
                    $msg = 'Active Webhook URL: ' . $liveUrl . ' | Pending queue: ' . $pendingCnt;
                    if ($lastErr !== '') {
                        $msg .= ' | Last Telegram delivery error: ' . $lastErr;
                        flash_set('error', $msg);
                    } else {
                        flash_set('success', $msg . ' (Healthy)');
                    }
                }
            } else {
                flash_set('error', 'Could not check webhook status: ' . ($res['error'] ?? 'Unknown error'));
            }
        }
        redirect('admin/settings.php?tab=telegram');
    }

    if (($_POST['action'] ?? '') === 'delete_tg_webhook') {
        if ($effectiveIngestToken === '') {
            flash_set('error', 'Please enter a Bot Token first.');
        } else {
            $res = telegram_delete_webhook($effectiveIngestToken);
            if (!empty($res['ok'])) {
                log_admin_action('delete_telegram_webhook', 'settings', null, 'Removed Telegram webhook');
                flash_set('success', 'Telegram Webhook removed. You can use "Fetch New Posts Now" anytime to pull posts manually.');
            } else {
                flash_set('error', 'Could not remove webhook: ' . ($res['error'] ?? 'Unknown error'));
            }
        }
        redirect('admin/settings.php?tab=telegram');
    }

    if (($_POST['action'] ?? '') === 'sync_tg_updates') {
        if ($effectiveIngestToken === '') {
            flash_set('error', 'Please enter a Bot Token first.');
        } else {
            $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
                ->execute(['telegram_ingest_enabled', '1']);
            setting_reset_cache();
            $syncRes = telegram_sync_updates($pdo, $effectiveIngestToken);
            if (!empty($syncRes['ok'])) {
                $reasonSummary = !empty($syncRes['reasons']) ? (' (' . implode('; ', array_slice($syncRes['reasons'], 0, 3)) . ')') : '';
                log_admin_action('sync_telegram_updates', 'deal', null, 'Imported ' . $syncRes['imported'] . ', skipped ' . $syncRes['skipped'] . $reasonSummary);
                if ((int) $syncRes['total'] === 0) {
                    flash_set('error', 'Telegram returned 0 new updates for this bot. Important: Telegram bots ONLY receive NEW posts sent AFTER the bot was added as Admin to the channel (old channel history cannot be pulled). Also make sure EarnKaro posts are going into this exact channel (or forward any deal directly to @OfferDimeIngestBot and click Sync again).');
                } else {
                    flash_set('success', 'Sync complete! Imported ' . $syncRes['imported'] . ' new deal(s), skipped ' . $syncRes['skipped'] . $reasonSummary . '.');
                }
            } else {
                flash_set('error', 'Sync failed: ' . ($syncRes['error'] ?? 'Unknown error'));
            }
        }
        redirect('admin/settings.php?tab=telegram');
    }

    if (($_POST['action'] ?? '') === 'test_smtp') {
        $adminMe = current_admin_user();
        $testTo = trim((string) ($_POST['smtp_test_to'] ?? ($adminMe['email'] ?? $smtpUser)));
        $res = smtp_send_mail(
            $testTo,
            '[' . $siteName . '] Gmail SMTP Test Successful',
            '<p>Your Gmail SMTP configuration on <strong>' . htmlspecialchars($siteName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong> is working. Forgot Password OTP emails will be delivered here.</p>',
            [
                'host'      => $smtpHost,
                'port'      => (int) $smtpPort,
                'user'      => $smtpUser,
                'pass'      => $smtpPass,
                'from_name' => $smtpFromName !== '' ? $smtpFromName : $siteName,
            ]
        );
        if (!empty($res['ok'])) {
            flash_set('success', 'Settings saved and test OTP email sent to ' . $testTo . '!');
        } else {
            flash_set('error', 'Settings saved, but Gmail SMTP test failed: ' . ($res['error'] ?? 'Unknown error'));
        }
        redirect('admin/settings.php?tab=smtp');
    }

    flash_set('success', 'Settings saved.');
    redirect('admin/settings.php?tab=' . urlencode($postTab));
}

$curr = [];
$rows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll();
foreach ($rows as $row) {
    $curr[$row['key']] = (string) ($row['value'] ?? '');
}

$siteNameVal          = $curr['site_name'] ?? 'DealSite';
$contactEmailVal      = $curr['contact_email'] ?? '';
$contactPhoneVal      = $curr['contact_phone'] ?? '';
$businessStreetVal    = $curr['business_street'] ?? '';
$businessCityVal      = $curr['business_city'] ?? '';
$businessRegionVal    = $curr['business_region'] ?? '';
$businessPostalVal    = $curr['business_postal_code'] ?? '';
$businessCountryVal   = $curr['business_country'] ?? '';
$amazonTagVal         = $curr['amazon_tag'] ?? '';
$amazonUsTagVal       = $curr['amazon_us_tag'] ?? '';
$usAutoRedirectVal    = ($curr['us_auto_redirect'] ?? '1') === '1';
$usAutoEnabledVal     = ($curr['us_auto_enabled'] ?? '1') === '1';
$usRotBrandsVal       = ($curr['us_rot_brands_per_tick'] ?? '') !== '' ? $curr['us_rot_brands_per_tick'] : '5';
$usRotBatchVal        = ($curr['us_rot_batch_limit'] ?? '') !== '' ? $curr['us_rot_batch_limit'] : '2';
$usRotQueue           = us_rotation_brands_queue();
$usRotTotal           = count($usRotQueue);
$usRotDateVal         = $curr['us_rot_date'] ?? '';
$usRotIdxVal          = ($usRotDateVal === date('Y-m-d')) ? ((int) ($curr['us_rot_index'] ?? 0)) : 0;
if ($usRotTotal > 0) {
    $usRotIdxVal = (($usRotIdxVal % $usRotTotal) + $usRotTotal) % $usRotTotal;
}
$usNextBrandVal       = ($usRotTotal > 0 && isset($usRotQueue[$usRotIdxVal]))
    ? $usRotQueue[$usRotIdxVal]['label']
    : 'Amazon US (#1)';
$usLastSummaryVal     = trim((string) ($curr['us_rot_last_summary'] ?? 'Not run yet'));
$usCronUrlVal         = production_url('us-sync.php?key=' . rawurlencode(cuelinks_get_or_create_cron_secret($pdo)));
$cuelinksVal           = ($curr['cuelinks_id'] ?? '') !== '' ? $curr['cuelinks_id'] : ($curr['cuelinks_pub_id'] ?? '');
$cuelinksApiKeyVal     = $curr['cuelinks_api_key'] ?? '';
$cuelinksAutoConvVal   = ($curr['cuelinks_auto_convert'] ?? '1') === '1';
$cuelinksJsEnabledVal  = ($curr['cuelinks_js_enabled'] ?? '1') === '1';
$cuelinksAutoRotVal    = ($curr['cuelinks_auto_enabled'] ?? '1') === '1';
$cuelinksRotBrandsVal  = ($curr['cuelinks_rot_brands_per_tick'] ?? '') !== '' ? $curr['cuelinks_rot_brands_per_tick'] : '3';
$cuelinksRotBatchVal   = ($curr['cuelinks_rot_batch_limit'] ?? '') !== '' ? $curr['cuelinks_rot_batch_limit'] : '2';
$cuelinksRotQueue      = cuelinks_rotation_brands_queue();
$cuelinksRotTotal      = count($cuelinksRotQueue);
$cuelinksRotDateVal    = $curr['cuelinks_rot_date'] ?? '';
$cuelinksRotIdxVal     = ($cuelinksRotDateVal === date('Y-m-d')) ? ((int) ($curr['cuelinks_rot_index'] ?? 0)) : 0;
if ($cuelinksRotTotal > 0) {
    $cuelinksRotIdxVal = (($cuelinksRotIdxVal % $cuelinksRotTotal) + $cuelinksRotTotal) % $cuelinksRotTotal;
}
$cuelinksNextBrandVal  = ($cuelinksRotTotal > 0 && isset($cuelinksRotQueue[$cuelinksRotIdxVal]))
    ? $cuelinksRotQueue[$cuelinksRotIdxVal]['label']
    : 'Amazon India (#1)';
$cuelinksRotLastSummaryVal = trim((string) ($curr['cuelinks_rot_last_summary'] ?? 'Not run yet'));
$cuelinksCronSecretVal = cuelinks_get_or_create_cron_secret($pdo);
$cuelinksCronUrlVal    = production_url('auto-sync.php?key=' . rawurlencode($cuelinksCronSecretVal));
$cuelinksImportModeVal = $curr['cuelinks_import_mode'] ?? 'approved';
if (!in_array($cuelinksImportModeVal, ['pending', 'approved'], true)) {
    $cuelinksImportModeVal = 'approved';
}
$cuelinksImportLimVal  = ($curr['cuelinks_import_limit'] ?? '') !== '' ? $curr['cuelinks_import_limit'] : '10';
$cuelinksCatIdsVal     = array_values(array_filter(array_map('trim', explode(',', (string) ($curr['cuelinks_category_ids'] ?? ''))), 'ctype_digit'));
$cuelinksBrandQueryVal = $curr['cuelinks_brand_query'] ?? '';
$cuelinksProdOnlyVal   = ($curr['cuelinks_product_deals_only'] ?? '1') === '1';
$cuelinksVerifyMetaVal = $curr['cuelinks_verification_meta'] ?? '';
$cuelinksBrandReport   = $_SESSION['cuelinks_brand_report'] ?? null;
unset($_SESSION['cuelinks_brand_report']);
$cuelinksEnabledNow    = ($cuelinksVal !== '' && $cuelinksApiKeyVal !== '');
$adsCodeVal           = $curr['ads_code'] ?? '';
$gscVal               = $curr['google_search_console'] ?? '';
$gaVal                = $curr['google_analytics_id'] ?? '';
$seoEnabledNow        = (extract_google_verification_token($gscVal) !== '' || $gaVal !== '');
$sitemapUrlVal        = production_url('sitemap.xml');
$telegramBotTokenVal  = $curr['telegram_bot_token'] ?? '';
$telegramChannelIdVal = $curr['telegram_channel_id'] ?? '';
$telegramAutoModeVal  = $curr['telegram_auto_mode'] ?? 'approved';
if (!in_array($telegramAutoModeVal, ['approved', 'pending', 'both', 'off'], true)) {
    $telegramAutoModeVal = 'approved';
}
$telegramIngestEnabledVal  = ($curr['telegram_ingest_enabled'] ?? '0') === '1';
$telegramIngestTokenVal    = $curr['telegram_ingest_bot_token'] ?? '';
$telegramIngestChannelVal  = $curr['telegram_ingest_channel_id'] ?? '';
$telegramIngestModeVal     = $curr['telegram_ingest_mode'] ?? 'pending';
if (!in_array($telegramIngestModeVal, ['pending', 'approved'], true)) {
    $telegramIngestModeVal = 'pending';
}
$telegramIngestSecretVal   = ($curr['telegram_ingest_secret'] ?? '') !== '' ? $curr['telegram_ingest_secret'] : bin2hex(random_bytes(16));
$telegramWebhookDefaultUrl = production_url('telegram-webhook.php');
$telegramWebhookUrlVal     = ($curr['telegram_ingest_webhook_url'] ?? '') !== ''
    ? normalize_production_domain_url((string) $curr['telegram_ingest_webhook_url'], 'telegram-webhook.php')
    : $telegramWebhookDefaultUrl;
$tgEnabledNow              = (($telegramBotTokenVal !== '' && $telegramChannelIdVal !== '') || $telegramIngestEnabledVal);
$googleClientIdVal     = $curr['google_client_id'] ?? '';
$googleClientSecretVal = $curr['google_client_secret'] ?? '';
$googleEnabledNow      = ($googleClientIdVal !== '' && $googleClientSecretVal !== '');
$googleRedirectUriVal  = production_url('google-callback.php');
$smtpHostVal           = ($curr['smtp_host'] ?? '') !== '' ? $curr['smtp_host'] : 'smtp.gmail.com';
$smtpPortVal           = ($curr['smtp_port'] ?? '') !== '' ? $curr['smtp_port'] : '587';
$smtpUserVal           = $curr['smtp_user'] ?? '';
$smtpPassVal           = $curr['smtp_pass'] ?? '';
$smtpFromNameVal       = ($curr['smtp_from_name'] ?? '') !== '' ? $curr['smtp_from_name'] : $siteNameVal;
$smtpEnabledNow        = ($smtpUserVal !== '' && $smtpPassVal !== '');
$blockedWordsVal       = $curr['blocked_words'] ?? '';
$blockedDomainsVal     = $curr['blocked_domains'] ?? '';
$trustedThresholdVal   = ($curr['trusted_auto_approve_threshold'] ?? '') !== '' ? $curr['trusted_auto_approve_threshold'] : '5';
$emailVerifyRegVal     = ($curr['email_verify_on_register'] ?? '0') === '1';

$adminPageTitle = 'Settings';
require_once __DIR__ . '/_header.php';
?>

<div class="card p-3 p-md-4" style="max-width: 860px;">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h6 fw-bold mb-1">OfferDime Configuration</h2>
            <p class="small text-muted-custom mb-0">
                Manage site details, moderation rules, backups, affiliate tracking, ads, Telegram, Google Sign-In, and Gmail OTP.
            </p>
        </div>
    </div>

    <!-- Separate Fast Tabs -->
    <ul class="nav nav-pills admin-settings-tabs gap-2 pb-3 mb-4 border-bottom flex-wrap" id="adminSettingsTabList" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'general' ? 'active' : '' ?>" id="tab-btn-general"
                    data-bs-toggle="tab" data-bs-target="#pane-general" data-tab-key="general" type="button" role="tab">
                General &amp; Affiliate
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'cuelinks' ? 'active' : '' ?> d-inline-flex align-items-center gap-2" id="tab-btn-cuelinks"
                    data-bs-toggle="tab" data-bs-target="#pane-cuelinks" data-tab-key="cuelinks" type="button" role="tab">
                <span>Cuelinks Auto-Post</span>
                <span class="badge rounded-pill <?= $cuelinksEnabledNow ? 'text-bg-success' : 'text-bg-light border text-muted' ?>" style="font-size: 0.68rem;">
                    <?= $cuelinksEnabledNow ? 'On' : 'Off' ?>
                </span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'us' ? 'active' : '' ?> d-inline-flex align-items-center gap-2" id="tab-btn-us"
                    data-bs-toggle="tab" data-bs-target="#pane-us" data-tab-key="us" type="button" role="tab">
                <span>US Deals &amp; Geo</span>
                <span class="badge rounded-pill <?= $usAutoEnabledVal ? 'text-bg-success' : 'text-bg-light border text-muted' ?>" style="font-size: 0.68rem;">
                    <?= $usAutoEnabledVal ? 'On' : 'Off' ?>
                </span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'moderation' ? 'active' : '' ?>" id="tab-btn-moderation"
                    data-bs-toggle="tab" data-bs-target="#pane-moderation" data-tab-key="moderation" type="button" role="tab">
                Safety &amp; Backup
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'ads' ? 'active' : '' ?>" id="tab-btn-ads"
                    data-bs-toggle="tab" data-bs-target="#pane-ads" data-tab-key="ads" type="button" role="tab">
                Ads &amp; Scripts
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'seo' ? 'active' : '' ?> d-inline-flex align-items-center gap-2" id="tab-btn-seo"
                    data-bs-toggle="tab" data-bs-target="#pane-seo" data-tab-key="seo" type="button" role="tab">
                <span>Search Console &amp; Analytics</span>
                <span class="badge rounded-pill <?= $seoEnabledNow ? 'text-bg-success' : 'text-bg-light border text-muted' ?>" style="font-size: 0.68rem;">
                    <?= $seoEnabledNow ? 'On' : 'Off' ?>
                </span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'telegram' ? 'active' : '' ?> d-inline-flex align-items-center gap-2" id="tab-btn-telegram"
                    data-bs-toggle="tab" data-bs-target="#pane-telegram" data-tab-key="telegram" type="button" role="tab">
                <span>Telegram Auto-Post</span>
                <span class="badge rounded-pill <?= $tgEnabledNow ? 'text-bg-success' : 'text-bg-light border text-muted' ?>" style="font-size: 0.68rem;">
                    <?= $tgEnabledNow ? 'On' : 'Off' ?>
                </span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'google' ? 'active' : '' ?> d-inline-flex align-items-center gap-2" id="tab-btn-google"
                    data-bs-toggle="tab" data-bs-target="#pane-google" data-tab-key="google" type="button" role="tab">
                <span>Google Sign-In</span>
                <span class="badge rounded-pill <?= $googleEnabledNow ? 'text-bg-success' : 'text-bg-light border text-muted' ?>" style="font-size: 0.68rem;">
                    <?= $googleEnabledNow ? 'On' : 'Off' ?>
                </span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === 'smtp' ? 'active' : '' ?> d-inline-flex align-items-center gap-2" id="tab-btn-smtp"
                    data-bs-toggle="tab" data-bs-target="#pane-smtp" data-tab-key="smtp" type="button" role="tab">
                <span>Gmail SMTP (OTP)</span>
                <span class="badge rounded-pill <?= $smtpEnabledNow ? 'text-bg-success' : 'text-bg-light border text-muted' ?>" style="font-size: 0.68rem;">
                    <?= $smtpEnabledNow ? 'On' : 'Off' ?>
                </span>
            </button>
        </li>
    </ul>

    <form method="post" action="<?= e(url('admin/settings.php')) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="active_tab" id="settingsActiveTab" value="<?= e($activeTab) ?>">

        <div class="tab-content" id="adminSettingsTabContent">
            <!-- Tab 1: General & Affiliate -->
            <div class="tab-pane fade <?= $activeTab === 'general' ? 'show active' : '' ?>" id="pane-general" role="tabpanel" aria-labelledby="tab-btn-general">
                <h3 class="h6 fw-bold mb-1">Site &amp; Affiliate Tracking</h3>
                <p class="text-muted small mb-3">Applies across headers, footers, Amazon tag injection, and Cuelinks scripts.</p>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="setSiteName" class="form-label small fw-semibold">Site Name</label>
                        <input type="text" id="setSiteName" name="site_name" class="form-control"
                               value="<?= e($siteNameVal) ?>" maxlength="80" placeholder="OfferDime">
                    </div>
                    <div class="col-md-4">
                        <label for="setAmazonTag" class="form-label small fw-semibold">Amazon India Tag (<code>.in</code>)</label>
                        <input type="text" id="setAmazonTag" name="amazon_tag" class="form-control"
                               value="<?= e($amazonTagVal) ?>" maxlength="120" placeholder="e.g. offerdime-21">
                        <div class="form-text small">Appended as <code>tag=</code> on amazon.in links.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="setAmazonUsTag" class="form-label small fw-semibold">Amazon US Tag (<code>.com</code>)</label>
                        <input type="text" id="setAmazonUsTag" name="amazon_us_tag" class="form-control"
                               value="<?= e($amazonUsTagVal) ?>" maxlength="120" placeholder="e.g. offerdimeus-20">
                        <div class="form-text small">Appended as <code>tag=</code> on amazon.com US links.</div>
                    </div>
                    <div class="col-12">
                        <hr class="my-2">
                        <h4 class="h6 fw-bold mb-1">Business Contact &amp; Agent Schema (JSON-LD / Footer)</h4>
                        <p class="text-muted small mb-0">Populates machine-readable <code>mailto:</code>, <code>tel:</code>, and <code>Organization</code> address fields on the homepage &amp; Contact page.</p>
                    </div>
                    <div class="col-md-6">
                        <label for="setContactEmail" class="form-label small fw-semibold">Support Email</label>
                        <input type="email" id="setContactEmail" name="contact_email" class="form-control"
                               value="<?= e($contactEmailVal) ?>" maxlength="190" placeholder="support@offerdime.com">
                    </div>
                    <div class="col-md-6">
                        <label for="setContactPhone" class="form-label small fw-semibold">Support Telephone (with country code)</label>
                        <input type="text" id="setContactPhone" name="contact_phone" class="form-control"
                               value="<?= e($contactPhoneVal) ?>" maxlength="40" placeholder="+91 98XXXXXXXX">
                    </div>
                    <div class="col-md-4">
                        <label for="setBizStreet" class="form-label small fw-semibold">Street Address</label>
                        <input type="text" id="setBizStreet" name="business_street" class="form-control"
                               value="<?= e($businessStreetVal) ?>" maxlength="160" placeholder="Office / Building / Street">
                    </div>
                    <div class="col-md-3">
                        <label for="setBizCity" class="form-label small fw-semibold">City</label>
                        <input type="text" id="setBizCity" name="business_city" class="form-control"
                               value="<?= e($businessCityVal) ?>" maxlength="80" placeholder="New Delhi">
                    </div>
                    <div class="col-md-2">
                        <label for="setBizRegion" class="form-label small fw-semibold">State / Region</label>
                        <input type="text" id="setBizRegion" name="business_region" class="form-control"
                               value="<?= e($businessRegionVal) ?>" maxlength="60" placeholder="DL">
                    </div>
                    <div class="col-md-2">
                        <label for="setBizPostal" class="form-label small fw-semibold">Postal Code</label>
                        <input type="text" id="setBizPostal" name="business_postal_code" class="form-control"
                               value="<?= e($businessPostalVal) ?>" maxlength="20" placeholder="110001">
                    </div>
                    <div class="col-md-1">
                        <label for="setBizCountry" class="form-label small fw-semibold">Country</label>
                        <input type="text" id="setBizCountry" name="business_country" class="form-control text-uppercase"
                               value="<?= e($businessCountryVal) ?>" maxlength="2" placeholder="IN">
                    </div>
                    <div class="col-12">
                        <div class="alert alert-light border small mb-0">
                            Cuelinks Channel ID, API v3 Key, auto-link conversion, aur auto-post importer settings ab dedicated <strong>Cuelinks Auto-Post</strong> tab me hain.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab: Cuelinks API v3 Affiliate & Auto-Post -->
            <div class="tab-pane fade <?= $activeTab === 'cuelinks' ? 'show active' : '' ?>" id="pane-cuelinks" role="tabpanel" aria-labelledby="tab-btn-cuelinks">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <h3 class="h6 fw-bold mb-0">Cuelinks Publisher API v3 &amp; Link Converter</h3>
                    <span class="badge <?= $cuelinksEnabledNow ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= $cuelinksEnabledNow ? 'Connected (cid=' . e($cuelinksVal) . ')' : 'Not Configured' ?>
                    </span>
                </div>
                <p class="text-muted small mb-3">
                    Converts user-submitted deal links into your tracked Cuelinks links on approval AND auto-imports live Cuelinks offers into Admin / Website.
                </p>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="setCuelinks" class="form-label small fw-semibold">Cuelinks Channel ID (<code>cuelinks_id</code>)</label>
                        <input type="text" id="setCuelinks" name="cuelinks_id" class="form-control font-monospace"
                               value="<?= e($cuelinksVal) ?>" maxlength="120" placeholder="e.g. 339971">
                        <div class="form-text small">From Account → My Channels.</div>
                    </div>

                    <div class="col-md-8">
                        <label for="setCuelinksApiKey" class="form-label small fw-semibold">Cuelinks Publisher API v3 Key</label>
                        <input type="text" id="setCuelinksApiKey" name="cuelinks_api_key" class="form-control font-monospace small"
                               value="<?= e($cuelinksApiKeyVal) ?>" placeholder="Paste Cuelinks API Token">
                        <div class="form-text small">Used for server-side link conversion &amp; live offer sync.</div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="setCueAutoConvert" name="cuelinks_auto_convert" value="1"
                                   <?= $cuelinksAutoConvVal ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setCueAutoConvert">
                                Auto-Convert User Deal URLs to Cuelinks on Approval
                            </label>
                            <div class="form-text">Replaces user links on Flipkart/Myntra/Ajio/etc. with your <code>linksredirect.com?cid=...</code> link.</div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="setCueJsEnabled" name="cuelinks_js_enabled" value="1"
                                   <?= $cuelinksJsEnabledVal ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setCueJsEnabled">
                                Load Cuelinks JS Auto-Converter (<code>cuelinksv2.js</code>)
                            </label>
                            <div class="form-text">Also monetizes direct merchant links automatically in visitor browsers.</div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="setCueImportMode" class="form-label small fw-semibold">Auto-Imported Offers Status</label>
                        <select id="setCueImportMode" name="cuelinks_import_mode" class="form-select">
                            <option value="approved" <?= $cuelinksImportModeVal === 'approved' ? 'selected' : '' ?>>Auto-Approve Directly on Website (+ Telegram Auto-Post)</option>
                            <option value="pending" <?= $cuelinksImportModeVal === 'pending' ? 'selected' : '' ?>>Save in Admin Pending Queue (Review Before Live)</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label for="setCueImportLimit" class="form-label small fw-semibold">Offers Per Sync Batch</label>
                        <select id="setCueImportLimit" name="cuelinks_import_limit" class="form-select">
                            <?php foreach (['5', '10', '20', '30'] as $limOpt): ?>
                                <option value="<?= $limOpt ?>" <?= $cuelinksImportLimVal === $limOpt ? 'selected' : '' ?>><?= $limOpt ?> latest offers</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label for="setCueBrandQuery" class="form-label small fw-semibold">Brand / Keyword Filter</label>
                        <input type="text" id="setCueBrandQuery" name="cuelinks_brand_query" class="form-control"
                               value="<?= e($cuelinksBrandQueryVal) ?>" placeholder="Optional e.g. Ajio">
                    </div>

                    <div class="col-12">
                        <label for="setCueVerifyMeta" class="form-label small fw-semibold">Cuelinks / Affiliate Website Verification <code>&lt;meta&gt;</code> Tag (<code>&lt;head&gt;</code>)</label>
                        <input type="text" id="setCueVerifyMeta" name="cuelinks_verification_meta" class="form-control font-monospace small"
                               value="<?= e($cuelinksVerifyMetaVal) ?>"
                               placeholder='<meta name="cuelinks-site-verification" content="your-code-here" />'>
                        <div class="form-text small">
                            Paste the exact <code>&lt;meta ...&gt;</code> HTML tag generated by Cuelinks (for your Website Channel verification). It renders inside <code>&lt;head&gt;</code> on all public pages.
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="setCueProdOnly" name="cuelinks_product_deals_only" value="1"
                                   <?= $cuelinksProdOnlyVal ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setCueProdOnly">
                                Prefer Specific Product / Collection Deals (Skip Homepage Brand Ads &amp; Balance Across Brands)
                            </label>
                            <div class="form-text">Pulls product-level links across multiple categories &amp; brands and grabs the product&rsquo;s own image when available.</div>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold mb-1">Category-Wise Auto-Post Filter (Tick categories to balance imports across them; leave unticked for all)</label>
                        <div class="row g-2 p-2 rounded-3 border bg-light mx-0">
                            <?php foreach (cuelinks_categories_catalog() as $cidKey => $cidLabel): ?>
                                <div class="col-6 col-sm-4 col-md-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="cuelinks_category_ids[]"
                                               id="cueCat_<?= e($cidKey) ?>" value="<?= e($cidKey) ?>"
                                               <?= in_array($cidKey, $cuelinksCatIdsVal, true) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="cueCat_<?= e($cidKey) ?>">
                                            <?= e($cidLabel) ?>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="p-3 rounded-3 border bg-light">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <div>
                                    <h4 class="h6 fw-bold mb-0">5-Minute 3-Brand Autopilot Fetcher (+ Telegram Auto-Post)</h4>
                                    <div class="small text-muted">Fetches <?= e($cuelinksRotBrandsVal) ?> brands every 5 minutes across Top 100 Brands + Other Brands, auto-posts approved deals to Telegram, and resets daily at midnight IST.</div>
                                </div>
                                <span class="badge <?= $cuelinksAutoRotVal ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= $cuelinksAutoRotVal ? ('Slot ' . ($cuelinksRotIdxVal + 1) . ' / ' . $cuelinksRotTotal) : 'Paused' ?>
                                </span>
                            </div>

                            <div class="row g-3 mb-2">
                                <div class="col-md-6 d-flex align-items-center">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                               id="setCueAutoRot" name="cuelinks_auto_enabled" value="1"
                                               <?= $cuelinksAutoRotVal ? 'checked' : '' ?>>
                                        <label class="form-check-label small fw-semibold" for="setCueAutoRot">
                                            Enable 5-Min Autopilot &amp; Telegram Auto-Post
                                        </label>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="setCueRotBrands" class="form-label small fw-semibold mb-1">Brands Per 5 Min</label>
                                    <select id="setCueRotBrands" name="cuelinks_rot_brands_per_tick" class="form-select form-select-sm">
                                        <?php foreach (['1', '2', '3', '5'] as $bPer): ?>
                                            <option value="<?= $bPer ?>" <?= $cuelinksRotBrandsVal === $bPer ? 'selected' : '' ?>><?= $bPer ?> brand(s) / 5 min</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="setCueRotLimit" class="form-label small fw-semibold mb-1">Max Deals / Brand</label>
                                    <select id="setCueRotLimit" name="cuelinks_rot_batch_limit" class="form-select form-select-sm">
                                        <?php foreach (['2', '3', '5', '10'] as $rLim): ?>
                                            <option value="<?= $rLim ?>" <?= $cuelinksRotBatchVal === $rLim ? 'selected' : '' ?>><?= $rLim ?> deals / brand</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="small mb-2">
                                <div><strong>Next Scheduled Brand:</strong> <?= e($cuelinksNextBrandVal) ?> <span class="text-muted">(Cycle resets daily at 00:00 IST)</span></div>
                                <div><strong>Last Sync Run:</strong> <span class="text-muted"><?= e($cuelinksRotLastSummaryVal) ?></span></div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Hostinger 5-Min Cron Command (<code>*/5 * * * *</code>) — runs 24&times;7 even without visitors</label>
                                <div class="input-group input-group-sm mb-2">
                                    <input type="text" class="form-control font-monospace bg-white"
                                           value="php <?= e(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron' . DIRECTORY_SEPARATOR . 'import-cuelinks.php') ?>" readonly onclick="this.select();">
                                    <button type="button" class="btn btn-outline-secondary" data-copy-text="php <?= e(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron' . DIRECTORY_SEPARATOR . 'import-cuelinks.php') ?>">Copy</button>
                                </div>
                                <label class="form-label small fw-semibold mb-1">OR 5-Min Web Cron URL (Hostinger URL Cron / cron-job.org / UptimeRobot)</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control font-monospace bg-white"
                                           value="<?= e($cuelinksCronUrlVal) ?>" readonly onclick="this.select();">
                                    <button type="button" class="btn btn-outline-secondary" data-copy-text="<?= e($cuelinksCronUrlVal) ?>">Copy</button>
                                </div>
                                <div class="form-text small">Add the above <code>*/5 * * * *</code> job in Hostinger hPanel &rarr; Advanced &rarr; Cron Jobs for exact 5-minute 24&times;7 autopilot + Telegram posting without manual refreshes.</div>
                            </div>

                            <button type="submit" name="action" value="run_rotation_now" class="btn btn-outline-dark btn-sm fw-semibold">
                                Run Next 3 Brands Now (Test 5-Min Tick)
                            </button>
                        </div>
                    </div>

                    <div class="col-12 d-flex flex-wrap gap-2 pt-1">
                        <button type="submit" name="action" value="test_cuelinks" class="btn btn-outline-primary btn-sm">
                            Save &amp; Test Cuelinks API
                        </button>
                        <button type="submit" name="action" value="check_cuelinks_brands" class="btn btn-outline-secondary btn-sm">
                            Check Top Brand Approvals (Flipkart / Myntra / Ajio)
                        </button>
                        <button type="submit" name="action" value="sync_cuelinks_offers" class="btn btn-primary btn-sm">
                            Sync Cuelinks Offers Now
                        </button>
                        <button type="submit" name="action" value="sync_cuelinks_all" class="btn btn-outline-success btn-sm">
                            Sync ALL Cuelinks Catalog (All Brands &amp; Categories)
                        </button>
                    </div>

                    <?php if (is_array($cuelinksBrandReport) && !empty($cuelinksBrandReport)): ?>
                        <div class="col-12">
                            <div class="table-responsive border rounded-3">
                                <table class="table table-sm align-middle mb-0 small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Brand</th>
                                            <th>Campaign</th>
                                            <th>Domain</th>
                                            <th>Cuelinks Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($cuelinksBrandReport as $br): ?>
                                            <?php
                                            $stRaw = (string) ($br['access_status'] ?? 'unknown');
                                            $isOk = in_array($stRaw, ['open', 'approved'], true);
                                            ?>
                                            <tr>
                                                <td class="fw-semibold"><?= e((string) $br['brand']) ?></td>
                                                <td><?= e((string) $br['name']) ?></td>
                                                <td class="font-monospace"><?= e((string) $br['domain']) ?></td>
                                                <td>
                                                    <span class="badge <?= $isOk ? 'text-bg-success' : 'text-bg-warning' ?>">
                                                        <?= e($stRaw) ?>
                                                    </span>
                                                    <?php if (!$isOk): ?>
                                                        <span class="text-muted ms-1">Apply in Cuelinks Dashboard → Campaigns</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab 2: Ads & Scripts -->
            <div class="tab-pane fade <?= $activeTab === 'ads' ? 'show active' : '' ?>" id="pane-ads" role="tabpanel" aria-labelledby="tab-btn-ads">
                <h3 class="h6 fw-bold mb-1">AdSense &amp; Display Ad Slots</h3>
                <p class="text-muted small mb-3">Rendered in the feed after every 7th deal, desktop sidebar, and deal detail pages.</p>

                <div class="mb-2">
                    <label for="setAdsCode" class="form-label small fw-semibold">Ads Code (HTML / AdSense snippet)</label>
                    <textarea id="setAdsCode" name="ads_code" rows="6" class="form-control font-monospace small"
                              placeholder="Paste your AdSense or banner HTML snippet here..."><?= e($adsCodeVal) ?></textarea>
                </div>
            </div>

            <!-- Tab 2b: Google Search Console & Google Analytics -->
            <div class="tab-pane fade <?= $activeTab === 'seo' ? 'show active' : '' ?>" id="pane-seo" role="tabpanel" aria-labelledby="tab-btn-seo">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <h3 class="h6 fw-bold mb-0">Google Search Console &amp; Analytics</h3>
                    <span class="badge <?= $seoEnabledNow ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= $seoEnabledNow ? 'Active on Website' : 'Not Configured' ?>
                    </span>
                </div>
                <p class="text-muted small mb-3">
                    Automatically adds Search Console verification meta tag and Google Analytics (GA4) tracking code to every public website page.
                </p>

                <div class="row g-3">
                    <div class="col-12">
                        <label for="setGscCode" class="form-label small fw-semibold">Google Search Console Verification (Meta Tag or Code)</label>
                        <input type="text" id="setGscCode" name="google_search_console" class="form-control font-monospace small"
                               value="<?= e($gscVal) ?>"
                               placeholder='<meta name="google-site-verification" content="your-verification-code" /> or just the code'>
                        <div class="form-text small">
                            Paste either the full <code>&lt;meta name="google-site-verification" ...&gt;</code> tag or only the <code>content</code> token.
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="setGaCode" class="form-label small fw-semibold">Google Analytics (GA4 Measurement ID or Full Script)</label>
                        <textarea id="setGaCode" name="google_analytics_id" rows="5" class="form-control font-monospace small"
                                  placeholder="G-XXXXXXXXXX  (or paste the full Google Analytics &lt;script&gt; code)"><?= e($gaVal) ?></textarea>
                        <div class="form-text small">
                            Supports both a Measurement ID (e.g. <code>G-XXXXXXXXXX</code>) and the full <code>&lt;script&gt;...&lt;/script&gt;</code> tag from Google Analytics.
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="setSitemapUrl" class="form-label small fw-semibold">XML Sitemap URL (Submit inside Google Search Console)</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="setSitemapUrl" class="form-control font-monospace bg-light"
                                   value="<?= e($sitemapUrlVal) ?>" readonly onclick="this.select();">
                            <button type="button" class="btn btn-outline-secondary" data-copy-text="<?= e($sitemapUrlVal) ?>">Copy</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 3: Telegram Auto-Post -->
            <div class="tab-pane fade <?= $activeTab === 'telegram' ? 'show active' : '' ?>" id="pane-telegram" role="tabpanel" aria-labelledby="tab-btn-telegram">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <h3 class="h6 fw-bold mb-0">Telegram Channel Auto-Post</h3>
                    <span class="badge <?= $tgEnabledNow ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= $tgEnabledNow ? 'Connected' : 'Not Configured' ?>
                    </span>
                </div>
                <p class="text-muted small mb-3">
                    Automatically post deals with photo, price, discount, coupon, and OfferDime link directly to your Telegram channel.
                </p>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="setTgToken" class="form-label small fw-semibold">Telegram Bot Token</label>
                        <input type="text" id="setTgToken" name="telegram_bot_token" class="form-control font-monospace small"
                               value="<?= e($telegramBotTokenVal) ?>" placeholder="1234567890:AAHxxxxxxxxxxxxxxxxxxxxxxxxx">
                        <div class="form-text">Get this from <code>@BotFather</code> using <code>/newbot</code>.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="setTgChannel" class="form-label small fw-semibold">Telegram Channel ID / Username</label>
                        <input type="text" id="setTgChannel" name="telegram_channel_id" class="form-control font-monospace small"
                               value="<?= e($telegramChannelIdVal) ?>" placeholder="@YourChannelUsername or -1001234567890">
                        <div class="form-text">Add your bot as <strong>Administrator</strong> with <em>Post Messages</em> permission.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="setTgMode" class="form-label small fw-semibold">Auto-Send Trigger</label>
                        <select id="setTgMode" name="telegram_auto_mode" class="form-select">
                            <option value="approved" <?= $telegramAutoModeVal === 'approved' ? 'selected' : '' ?>>When Deal is Approved in Admin (Recommended)</option>
                            <option value="pending" <?= $telegramAutoModeVal === 'pending' ? 'selected' : '' ?>>Immediately When New Deal Arrives (Pending)</option>
                            <option value="both" <?= $telegramAutoModeVal === 'both' ? 'selected' : '' ?>>Both (On Arrival + On Approval)</option>
                            <option value="off" <?= $telegramAutoModeVal === 'off' ? 'selected' : '' ?>>Off (Manual "Send to Telegram" Action Only)</option>
                        </select>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <button type="submit" name="action" value="test_telegram" class="btn btn-outline-primary">
                            Save &amp; Send Test Message
                        </button>
                    </div>
                </div>

                <div class="alert alert-light border small mt-3 mb-4">
                    <strong>Quick Setup (Outbound):</strong>
                    1) Open <code>@BotFather</code> → <code>/newbot</code> → copy Bot Token.
                    2) Open your Telegram Channel → <strong>Administrators → Add Admin</strong> → add your bot with <em>Post Messages</em> enabled.
                    3) Enter <code>@username</code> (public) or <code>-100...</code> ID (private) and click <strong>Save &amp; Send Test Message</strong>.
                </div>

                <hr class="my-4">

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <h3 class="h6 fw-bold mb-0">Receive Deals from Telegram / EarnKaro (Inbound Webhook)</h3>
                    <span class="badge <?= $telegramIngestEnabledVal ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= $telegramIngestEnabledVal ? 'Receiver Enabled' : 'Disabled' ?>
                    </span>
                </div>
                <p class="text-muted small mb-3">
                    Automatically import Telegram / EarnKaro channel posts (title, price, MRP, coupon, link &amp; photo) into Admin or directly onto your website.
                </p>

                <div class="row g-3">
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="setTgIngestEnabled" name="telegram_ingest_enabled" value="1"
                                   <?= $telegramIngestEnabledVal ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setTgIngestEnabled">
                                Enable Receiving Deals from Telegram Channel
                            </label>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="setTgIngestToken" class="form-label small fw-semibold">Listener Bot Token (Optional if same as above)</label>
                        <input type="text" id="setTgIngestToken" name="telegram_ingest_bot_token" class="form-control font-monospace small"
                               value="<?= e($telegramIngestTokenVal) ?>" placeholder="Leave blank to reuse Bot Token above">
                        <div class="form-text">Recommend using a separate Listener Bot in your source EarnKaro channel to avoid loops.</div>
                    </div>

                    <div class="col-md-6">
                        <label for="setTgIngestChannel" class="form-label small fw-semibold">Allowed Source Channel ID / Username</label>
                        <input type="text" id="setTgIngestChannel" name="telegram_ingest_channel_id" class="form-control font-monospace small"
                               value="<?= e($telegramIngestChannelVal) ?>" placeholder="-1001234567890 or @SourceChannel (optional)">
                        <div class="form-text">Only accept incoming posts from this channel (leave blank to allow any channel where the bot is Admin).</div>
                    </div>

                    <div class="col-md-6">
                        <label for="setTgIngestMode" class="form-label small fw-semibold">Imported Deal Status</label>
                        <select id="setTgIngestMode" name="telegram_ingest_mode" class="form-select">
                            <option value="pending" <?= $telegramIngestModeVal === 'pending' ? 'selected' : '' ?>>Save in Admin Pending Queue (Review Before Live — Recommended)</option>
                            <option value="approved" <?= $telegramIngestModeVal === 'approved' ? 'selected' : '' ?>>Auto-Approve &amp; Publish Directly on Website</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="setTgIngestSecret" class="form-label small fw-semibold">Webhook Secret Token</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="setTgIngestSecret" name="telegram_ingest_secret" class="form-control font-monospace bg-light"
                                   value="<?= e($telegramIngestSecretVal) ?>">
                            <button type="button" class="btn btn-outline-secondary" data-copy-text="<?= e($telegramIngestSecretVal) ?>">Copy</button>
                        </div>
                        <div class="form-text">Protects <code>telegram-webhook.php</code> from unauthorized requests.</div>
                    </div>

                    <div class="col-12">
                        <label for="setTgWebhookUrl" class="form-label small fw-semibold">Webhook URL (Must be HTTPS for Telegram Push)</label>
                        <div class="input-group input-group-sm">
                            <input type="url" id="setTgWebhookUrl" name="telegram_ingest_webhook_url" class="form-control font-monospace"
                                   value="<?= e($telegramWebhookUrlVal) ?>" placeholder="<?= e($telegramWebhookDefaultUrl) ?>">
                            <button type="button" class="btn btn-outline-secondary" data-copy-text="<?= e($telegramWebhookUrlVal) ?>">Copy URL</button>
                        </div>
                        <div class="form-text">
                            Always use your live domain HTTPS webhook URL (<code>https://www.offerdime.com/telegram-webhook.php</code>). Any local or IP URL entered here is automatically converted to <code>https://www.offerdime.com</code>.
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="p-3 rounded-3 border bg-light">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <div>
                                    <h4 class="h6 fw-bold mb-0">5-Minute 3-Brand Autopilot Fetcher (+ Telegram Auto-Post)</h4>
                                    <div class="small text-muted">Fetches <?= e($cuelinksRotBrandsVal) ?> brands every 5 minutes across Top 100 Brands + Other Brands, auto-posts approved deals to Telegram, and resets daily at midnight IST.</div>
                                </div>
                                <span class="badge <?= $cuelinksAutoRotVal ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= $cuelinksAutoRotVal ? ('Slot ' . ($cuelinksRotIdxVal + 1) . ' / ' . $cuelinksRotTotal) : 'Paused' ?>
                                </span>
                            </div>

                            <div class="row g-3 mb-2">
                                <div class="col-md-6 d-flex align-items-center">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                               id="setCueAutoRot" name="cuelinks_auto_enabled" value="1"
                                               <?= $cuelinksAutoRotVal ? 'checked' : '' ?>>
                                        <label class="form-check-label small fw-semibold" for="setCueAutoRot">
                                            Enable 5-Min Autopilot &amp; Telegram Auto-Post
                                        </label>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="setCueRotBrands" class="form-label small fw-semibold mb-1">Brands Per 5 Min</label>
                                    <select id="setCueRotBrands" name="cuelinks_rot_brands_per_tick" class="form-select form-select-sm">
                                        <?php foreach (['1', '2', '3', '5'] as $bPer): ?>
                                            <option value="<?= $bPer ?>" <?= $cuelinksRotBrandsVal === $bPer ? 'selected' : '' ?>><?= $bPer ?> brand(s) / 5 min</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="setCueRotLimit" class="form-label small fw-semibold mb-1">Max Deals / Brand</label>
                                    <select id="setCueRotLimit" name="cuelinks_rot_batch_limit" class="form-select form-select-sm">
                                        <?php foreach (['2', '3', '5', '10'] as $rLim): ?>
                                            <option value="<?= $rLim ?>" <?= $cuelinksRotBatchVal === $rLim ? 'selected' : '' ?>><?= $rLim ?> deals / brand</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="small mb-2">
                                <div><strong>Next Scheduled Brand:</strong> <?= e($cuelinksNextBrandVal) ?> <span class="text-muted">(Cycle resets daily at 00:00 IST)</span></div>
                                <div><strong>Last Sync Run:</strong> <span class="text-muted"><?= e($cuelinksRotLastSummaryVal) ?></span></div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Hostinger 5-Min Cron Command (<code>*/5 * * * *</code>) — runs 24&times;7 even without visitors</label>
                                <div class="input-group input-group-sm mb-2">
                                    <input type="text" class="form-control font-monospace bg-white"
                                           value="php <?= e(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron' . DIRECTORY_SEPARATOR . 'import-cuelinks.php') ?>" readonly onclick="this.select();">
                                    <button type="button" class="btn btn-outline-secondary" data-copy-text="php <?= e(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron' . DIRECTORY_SEPARATOR . 'import-cuelinks.php') ?>">Copy</button>
                                </div>
                                <label class="form-label small fw-semibold mb-1">OR 5-Min Web Cron URL (Hostinger URL Cron / cron-job.org / UptimeRobot)</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control font-monospace bg-white"
                                           value="<?= e($cuelinksCronUrlVal) ?>" readonly onclick="this.select();">
                                    <button type="button" class="btn btn-outline-secondary" data-copy-text="<?= e($cuelinksCronUrlVal) ?>">Copy</button>
                                </div>
                                <div class="form-text small">Add the above <code>*/5 * * * *</code> job in Hostinger hPanel &rarr; Advanced &rarr; Cron Jobs for exact 5-minute 24&times;7 autopilot + Telegram posting without manual refreshes.</div>
                            </div>

                            <button type="submit" name="action" value="run_rotation_now" class="btn btn-outline-dark btn-sm fw-semibold">
                                Run Next 3 Brands Now (Test 5-Min Tick)
                            </button>
                        </div>
                    </div>

                    <div class="col-12 d-flex flex-wrap gap-2 pt-1">
                        <button type="submit" name="action" value="activate_tg_webhook" class="btn btn-primary btn-sm">
                            Save &amp; Activate Webhook
                        </button>
                        <button type="submit" name="action" value="check_tg_webhook" class="btn btn-outline-secondary btn-sm">
                            Check Webhook Status
                        </button>
                        <button type="submit" name="action" value="delete_tg_webhook" class="btn btn-outline-danger btn-sm">
                            Remove Webhook
                        </button>
                        <button type="submit" name="action" value="sync_tg_updates" class="btn btn-outline-success btn-sm">
                            Fetch New Posts Now (Sync)
                        </button>
                    </div>
                </div>
            </div>

            <!-- Tab 4: Google Sign-In -->
            <div class="tab-pane fade <?= $activeTab === 'google' ? 'show active' : '' ?>" id="pane-google" role="tabpanel" aria-labelledby="tab-btn-google">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <h3 class="h6 fw-bold mb-0">Google / Gmail Sign-In (OAuth 2.0)</h3>
                    <span class="badge <?= $googleEnabledNow ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= $googleEnabledNow ? 'Enabled in Auth Popup' : 'Not Configured' ?>
                    </span>
                </div>
                <p class="text-muted small mb-3">
                    Allow visitors to directly log in or register using their Google / Gmail account (+50 Dimes to new signups).
                </p>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="setGoogleId" class="form-label small fw-semibold">Google Client ID</label>
                        <input type="text" id="setGoogleId" name="google_client_id" class="form-control font-monospace small"
                               value="<?= e($googleClientIdVal) ?>" placeholder="1234567890-xxxx.apps.googleusercontent.com">
                    </div>
                    <div class="col-md-6">
                        <label for="setGoogleSecret" class="form-label small fw-semibold">Google Client Secret</label>
                        <input type="text" id="setGoogleSecret" name="google_client_secret" class="form-control font-monospace small"
                               value="<?= e($googleClientSecretVal) ?>" placeholder="GOCSPX-xxxxxxxxxxxxxxxxxxxx">
                    </div>
                    <div class="col-12">
                        <label for="setGoogleRedirect" class="form-label small fw-semibold">Authorized Redirect URI (Copy into Google Cloud Console)</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="setGoogleRedirect" class="form-control font-monospace bg-light"
                                   value="<?= e($googleRedirectUriVal) ?>" readonly onclick="this.select();">
                            <button type="button" class="btn btn-outline-secondary" data-copy-text="<?= e($googleRedirectUriVal) ?>">Copy</button>
                        </div>
                    </div>
                </div>

                <div class="alert alert-light border small mt-3 mb-0">
                    <strong>Google Setup Steps:</strong>
                    1) Google Cloud Console → <strong>APIs &amp; Services → OAuth consent screen</strong> (External).
                    2) <strong>Credentials → Create Credentials → OAuth client ID → Web application</strong>.
                    3) Paste the <strong>Authorized Redirect URI</strong> above into <em>Authorized redirect URIs</em>.
                    4) Paste <strong>Client ID</strong> &amp; <strong>Client Secret</strong> here and click <strong>Save Settings</strong>.
                </div>
            </div>

            <!-- Tab 5: Gmail SMTP (OTP) -->
            <div class="tab-pane fade <?= $activeTab === 'smtp' ? 'show active' : '' ?>" id="pane-smtp" role="tabpanel" aria-labelledby="tab-btn-smtp">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <h3 class="h6 fw-bold mb-0">Gmail SMTP (Login &amp; Forgot Password OTP Emails)</h3>
                    <span class="badge <?= $smtpEnabledNow ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= $smtpEnabledNow ? 'Configured' : 'Not Configured' ?>
                    </span>
                </div>
                <p class="text-muted small mb-3">
                    Send 6-digit Login &amp; Forgot Password OTP codes directly to users&rsquo; Gmail accounts via a Gmail App Password.
                </p>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="setSmtpUser" class="form-label small fw-semibold">Gmail Address (SMTP User)</label>
                        <input type="email" id="setSmtpUser" name="smtp_user" class="form-control"
                               value="<?= e($smtpUserVal) ?>" placeholder="yourgmail@gmail.com">
                    </div>
                    <div class="col-md-6">
                        <label for="setSmtpPass" class="form-label small fw-semibold">Gmail App Password (16 characters)</label>
                        <input type="password" id="setSmtpPass" name="smtp_pass" class="form-control font-monospace small"
                               value="<?= e($smtpPassVal) ?>" placeholder="abcd efgh ijkl mnop">
                        <div class="form-text">Google Account → Security → 2-Step Verification → App passwords.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="setSmtpHost" class="form-label small fw-semibold">SMTP Host</label>
                        <input type="text" id="setSmtpHost" name="smtp_host" class="form-control"
                               value="<?= e($smtpHostVal) ?>" placeholder="smtp.gmail.com">
                    </div>
                    <div class="col-md-2">
                        <label for="setSmtpPort" class="form-label small fw-semibold">Port</label>
                        <input type="text" id="setSmtpPort" name="smtp_port" class="form-control"
                               value="<?= e($smtpPortVal) ?>" placeholder="587">
                    </div>
                    <div class="col-md-3">
                        <label for="setSmtpFrom" class="form-label small fw-semibold">Sender Name</label>
                        <input type="text" id="setSmtpFrom" name="smtp_from_name" class="form-control"
                               value="<?= e($smtpFromNameVal) ?>" placeholder="OfferDime">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" name="action" value="test_smtp" class="btn btn-outline-primary w-100">
                            Save &amp; Test OTP
                        </button>
                    </div>
                </div>
            </div>

            <!-- Tab: US Deals & Geo Routing -->
            <div class="tab-pane fade <?= $activeTab === 'us' ? 'show active' : '' ?>" id="pane-us" role="tabpanel" aria-labelledby="tab-btn-us">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <h3 class="h6 fw-bold mb-0">🇺🇸 US Top 100 Brands &amp; 8-Min Autopilot ($ USD)</h3>
                    <span class="badge <?= $usAutoEnabledVal ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= $usAutoEnabledVal ? ('Slot ' . ($usRotIdxVal + 1) . ' / ' . $usRotTotal) : 'Paused' ?>
                    </span>
                </div>
                <p class="text-muted small mb-3">
                    Rotates <strong><?= e($usRotBrandsVal) ?> US brands every 8 minutes</strong> across Top 100 US Brands (Top Brand tab) + Other US Brands (New tab) via Cuelinks US. Zero third-party blog wrappers, zero Telegram cross-posts.
                </p>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="setUsRedirect" name="us_auto_redirect" value="1"
                                   <?= $usAutoRedirectVal ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setUsRedirect">
                                Auto-Redirect US Human Visitors on <code>/</code> to <code>/us/</code>
                            </label>
                            <div class="form-text">Uses Cloudflare <code>CF-IPCountry</code> + IP cache. Googlebot, Bingbot &amp; AI crawlers are never redirected.</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="setUsAutoEnabled" name="us_auto_enabled" value="1"
                                   <?= $usAutoEnabledVal ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setUsAutoEnabled">
                                Enable 8-Min US 5-Brand Cuelinks Autopilot
                            </label>
                            <div class="form-text">Saves deals as <code>country='US', currency='USD'</code> and blocks <code>9to5toys</code> / Telegram posting.</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <label for="setUsBrands" class="form-label small fw-semibold">US Brands Per 8 Min</label>
                        <select id="setUsBrands" name="us_rot_brands_per_tick" class="form-select">
                            <?php foreach (['3', '5', '8'] as $bCnt): ?>
                                <option value="<?= $bCnt ?>" <?= $usRotBrandsVal === $bCnt ? 'selected' : '' ?>><?= $bCnt ?> brands / 8 min</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4">
                        <label for="setUsBatch" class="form-label small fw-semibold">Max Deals / Brand</label>
                        <select id="setUsBatch" name="us_rot_batch_limit" class="form-select">
                            <?php foreach (['2', '3', '5'] as $uLim): ?>
                                <option value="<?= $uLim ?>" <?= $usRotBatchVal === $uLim ? 'selected' : '' ?>><?= $uLim ?> deals / brand</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="p-3 rounded-3 border bg-light mb-3">
                    <div class="small mb-2">
                        <div><strong>Next Scheduled US Brand:</strong> <?= e($usNextBrandVal) ?> <span class="text-muted">(Cycle resets daily at 00:00 IST)</span></div>
                        <div><strong>Last US Sync Run:</strong> <span class="text-muted"><?= e($usLastSummaryVal) ?></span></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Hostinger 8-Min US Cron Command (<code>*/8 * * * *</code>)</label>
                        <div class="input-group input-group-sm mb-2">
                            <input type="text" class="form-control font-monospace bg-white"
                                   value="php <?= e(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron' . DIRECTORY_SEPARATOR . 'fetch_us_deals.php') ?>" readonly onclick="this.select();">
                            <button type="button" class="btn btn-outline-secondary" data-copy-text="php <?= e(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron' . DIRECTORY_SEPARATOR . 'fetch_us_deals.php') ?>">Copy</button>
                        </div>
                        <label class="form-label small fw-semibold mb-1">OR 8-Min US Web Cron URL</label>
                        <div class="input-group input-group-sm mb-2">
                            <input type="text" class="form-control font-monospace bg-white"
                                   value="<?= e($usCronUrlVal) ?>" readonly onclick="this.select();">
                            <button type="button" class="btn btn-outline-secondary" data-copy-text="<?= e($usCronUrlVal) ?>">Copy</button>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" name="action" value="run_us_sync_now" class="btn btn-outline-dark btn-sm fw-semibold">
                            Run Next 5 US Brands Now (Test 8-Min Tick)
                        </button>
                        <button type="submit" name="action" value="seed_us_brands" class="btn btn-outline-primary btn-sm fw-semibold">
                            Sync 100 US Brand Logos &amp; Stores
                        </button>
                    </div>
                </div>
            </div>

            <!-- Tab: Safety, Moderation & DB Backup -->
            <div class="tab-pane fade <?= $activeTab === 'moderation' ? 'show active' : '' ?>" id="pane-moderation" role="tabpanel" aria-labelledby="tab-btn-moderation">
                <h3 class="h6 fw-bold mb-1">Safety, Moderation &amp; Launch Automation</h3>
                <p class="text-muted small mb-3">
                    Configure spam blocklists, trusted poster auto-approval, signup email OTP verification, and database backups.
                </p>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="setTrustedThreshold" class="form-label small fw-semibold">Trusted Poster Auto-Approve Threshold</label>
                        <input type="number" id="setTrustedThreshold" name="trusted_auto_approve_threshold"
                               class="form-control" min="0" max="100" value="<?= e($trustedThresholdVal) ?>">
                        <div class="form-text">Number of approved deals required before a user&rsquo;s new deals auto-approve (default 5; set 0 to require manual review for everyone).</div>
                    </div>

                    <div class="col-md-6 d-flex align-items-center">
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="setEmailVerifyReg" name="email_verify_on_register" value="1"
                                   <?= $emailVerifyRegVal ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="setEmailVerifyReg">
                                Require 6-digit Email OTP Verification on Signup
                            </label>
                            <div class="form-text">Reduces fake accounts &amp; spam. Make sure Gmail SMTP tab is configured on production servers.</div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="setBlockedDomains" class="form-label small fw-semibold">Blocked Domains</label>
                        <textarea id="setBlockedDomains" name="blocked_domains" class="form-control font-monospace small" rows="4"
                                  placeholder="spam-site.com&#10;scamstore.in"><?= e($blockedDomainsVal) ?></textarea>
                        <div class="form-text">One domain per line or comma-separated (subdomains included automatically).</div>
                    </div>

                    <div class="col-md-6">
                        <label for="setBlockedWords" class="form-label small fw-semibold">Blocked Words / Spam Phrases</label>
                        <textarea id="setBlockedWords" name="blocked_words" class="form-control font-monospace small" rows="4"
                                  placeholder="casino&#10;free money&#10;whatsapp me"><?= e($blockedWordsVal) ?></textarea>
                        <div class="form-text">Checked on deal titles, descriptions, coupon codes, and comments.</div>
                    </div>
                </div>

                <div class="p-3 rounded-3 border bg-light">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div>
                            <h4 class="h6 fw-bold mb-0">Cron Jobs &amp; Database Backup</h4>
                            <div class="small text-muted">Keep expired deals hidden and download or schedule SQL backups safely.</div>
                        </div>
                        <button type="submit" name="action" value="download_backup" class="btn btn-outline-primary btn-sm fw-semibold">
                            Download SQL Backup (.sql)
                        </button>
                    </div>
                    <div class="small text-muted">
                        <div><strong>Auto-Expire Cron (every 10 min):</strong> <code>php <?= e(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron' . DIRECTORY_SEPARATOR . 'auto-expire.php') ?></code></div>
                        <div><strong>Daily DB Backup Cron (02:30 AM):</strong> <code>php <?= e(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cron' . DIRECTORY_SEPARATOR . 'backup-db.php') ?></code></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex align-items-center justify-content-between pt-3 mt-4 border-top">
            <span class="small text-muted-custom">Saves all tabs cleanly in one click.</span>
            <button type="submit" name="action" value="save" class="btn btn-primary-custom px-4">Save Settings</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const activeInput = document.getElementById('settingsActiveTab');
    document.querySelectorAll('#adminSettingsTabList [data-tab-key]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            const key = btn.getAttribute('data-tab-key') || 'general';
            if (activeInput) activeInput.value = key;
            try {
                const u = new URL(window.location.href);
                u.searchParams.set('tab', key);
                window.history.replaceState({}, '', u.toString());
            } catch (e) {}
        });
    });
});
</script>

<?php require_once __DIR__ . '/_footer.php'; ?>
