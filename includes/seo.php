<?php
/**
 * Centralized Technical & Programmatic SEO Helper for OfferDime (en-IN / India).
 * Handles render_seo_head(), clean canonicalization, robots rules, JSON-LD schemas,
 * rich Indian deal summaries, Store/Category guides & FAQs, and evergreen hubs.
 */

/**
 * Cleanly truncate text at word boundaries without exceeding $maxLen characters.
 */
function seo_truncate_text(string $text, int $maxLen = 155): string
{
    $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
    if ($clean === '' || mb_strlen($clean, 'UTF-8') <= $maxLen) {
        return $clean;
    }

    $slice = mb_substr($clean, 0, max(1, $maxLen - 1), 'UTF-8');
    $lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
    if ($lastSpace !== false && $lastSpace >= (int) floor($maxLen * 0.6)) {
        $slice = mb_substr($slice, 0, $lastSpace, 'UTF-8');
    }

    return rtrim($slice, " \t\n\r\0\x0B.,:-") . '…';
}

/**
 * Keep SEO titles concise (~60-65 chars) while preserving the "| OfferDime" brand suffix.
 */
function seo_truncate_title(string $title, string $brand = 'OfferDime', int $maxLen = 68): string
{
    $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($title)));
    if ($clean === '' || mb_strlen($clean, 'UTF-8') <= $maxLen) {
        return $clean;
    }

    $suffix = ' | ' . $brand;
    if (str_ends_with($clean, $suffix)) {
        $mainMax = max(20, $maxLen - mb_strlen($suffix, 'UTF-8'));
        $main = mb_substr($clean, 0, mb_strlen($clean, 'UTF-8') - mb_strlen($suffix, 'UTF-8'), 'UTF-8');
        $trimmedMain = seo_truncate_text($main, $mainMax);
        return rtrim($trimmedMain, '…') . $suffix;
    }

    return seo_truncate_text($clean, $maxLen);
}

/**
 * Build a clean canonical URL rooted at BASE_URL, stripping tracking & filter query params.
 */
function seo_clean_canonical(?string $explicitUrl = null): string
{
    if ($explicitUrl !== null && trim($explicitUrl) !== '') {
        $raw = trim($explicitUrl);
    } else {
        $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $pathOnly = (string) (parse_url($reqUri, PHP_URL_PATH) ?? '/');
        $raw = rtrim(BASE_URL, '/') . '/' . ltrim($pathOnly, '/');
        $rawQuery = (string) (parse_url($reqUri, PHP_URL_QUERY) ?? '');
        if ($rawQuery !== '') {
            parse_str($rawQuery, $qParams);
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'ref', 'sort', 'csort', 'auth', 'filter', 'next'] as $stripKey) {
                unset($qParams[$stripKey]);
            }
            if (!empty($qParams['tab']) && $qParams['tab'] === 'hot') {
                unset($qParams['tab']);
            }
            if (!empty($qParams['page']) && (int) $qParams['page'] <= 1) {
                unset($qParams['page']);
            }
            if (!empty($qParams)) {
                $raw .= '?' . http_build_query($qParams);
            }
        }
    }

    $parts = parse_url($raw);
    if ($parts === false || empty($parts['host'])) {
        return url('');
    }

    $baseParts = parse_url(BASE_URL);
    $scheme = $baseParts['scheme'] ?? ($parts['scheme'] ?? 'https');
    $host = $baseParts['host'] ?? $parts['host'];
    $port = isset($baseParts['port']) ? ':' . (int) $baseParts['port'] : '';
    $path = $parts['path'] ?? '/';
    $cleanQ = '';
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $p);
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'ref', 'sort', 'csort', 'auth', 'filter', 'next'] as $stripKey) {
            unset($p[$stripKey]);
        }
        if (!empty($p)) {
            $cleanQ = '?' . http_build_query($p);
        }
    }

    return $scheme . '://' . $host . $port . $path . $cleanQ;
}

/**
 * Render centralized <title>, meta description, robots, canonical, OpenGraph (en_IN), Twitter Card,
 * and JSON-LD structured data tags inside <head>.
 *
 * @param array<string, mixed> $meta
 */
function render_seo_head(array $meta): string
{
    $siteName = trim((string) ($meta['site_name'] ?? setting('site_name', 'OfferDime')));
    $rawTitle = trim((string) ($meta['title'] ?? $siteName));
    $title = !empty($meta['keep_full_title']) ? $rawTitle : seo_truncate_title($rawTitle, $siteName, 64);

    $rawDesc = trim((string) ($meta['description'] ?? ''));
    $ogLocale = trim((string) ($meta['og_locale'] ?? 'en_IN')) ?: 'en_IN';
    $isUsMeta = ($ogLocale === 'en_US');
    if ($rawDesc === '') {
        $rawDesc = $isUsMeta
            ? "Discover today's best US deals, promo codes, lightning price drops & verified discounts across Amazon, Walmart, Target & Best Buy on {$siteName}."
            : "Discover today's best online shopping deals, loot offers, price drops & verified coupon codes across Amazon, Flipkart, Myntra & Top Indian Brands on {$siteName}.";
    }
    $description = seo_truncate_text($rawDesc, 155);

    $currentScript = basename((string) ($_SERVER['PHP_SELF'] ?? 'index.php'));
    $privateScripts = ['search.php', 'post-deal.php', 'deal-edit.php', 'profile.php', 'bookmarks.php', 'deal-alerts.php', 'account-settings.php', 'gift-store.php', '404.php'];

    $robots = trim((string) ($meta['robots'] ?? ''));
    if ($robots === '') {
        if (!empty($meta['noindex'])) {
            $robots = 'noindex, nofollow';
        } elseif (in_array($currentScript, $privateScripts, true)) {
            $robots = ($currentScript === '404.php') ? 'noindex, nofollow' : 'noindex, follow';
        } else {
            $robots = 'index, follow, max-image-preview:large';
        }
    }

    $canonical = seo_clean_canonical(isset($meta['canonical']) ? (string) $meta['canonical'] : null);
    $ogType = trim((string) ($meta['og_type'] ?? 'website')) ?: 'website';
    $ogUrl = trim((string) ($meta['og_url'] ?? '')) ?: $canonical;
    $ogImage = trim((string) ($meta['og_image'] ?? '')) ?: url('assets/img/logo.png');
    $hreflangList = is_array($meta['hreflang'] ?? null) ? $meta['hreflang'] : [];
    $jsonLdRaw = $meta['json_ld'] ?? [];

    $out = [];
    $out[] = '<title>' . e($title) . '</title>';
    $out[] = '<meta name="robots" content="' . e($robots) . '">';
    $out[] = '<meta name="description" content="' . e($description) . '">';
    if (!str_starts_with($robots, 'noindex') && $canonical !== '') {
        $out[] = '<link rel="canonical" href="' . e($canonical) . '">';
    } elseif ($currentScript === 'search.php' && $canonical !== '') {
        $out[] = '<link rel="canonical" href="' . e(geo_region_url('search')) . '">';
    }

    if (!str_starts_with($robots, 'noindex') && !empty($hreflangList)) {
        foreach ($hreflangList as $hlCode => $hlHref) {
            if (is_string($hlCode) && is_string($hlHref) && $hlHref !== '') {
                $out[] = '<link rel="alternate" hreflang="' . e($hlCode) . '" href="' . e($hlHref) . '">';
            }
        }
    }

    // OpenGraph (en_IN / en_US)
    $out[] = '<meta property="og:locale" content="' . e($ogLocale) . '">';
    $out[] = '<meta property="og:locale:alternate" content="' . ($isUsMeta ? 'en_IN' : 'en_US') . '">';
    $out[] = '<meta property="og:type" content="' . e($ogType) . '">';
    $out[] = '<meta property="og:site_name" content="' . e($siteName) . '">';
    $out[] = '<meta property="og:title" content="' . e($title) . '">';
    $out[] = '<meta property="og:description" content="' . e($description) . '">';
    $out[] = '<meta property="og:url" content="' . e($ogUrl) . '">';
    if ($ogImage !== '') {
        $out[] = '<meta property="og:image" content="' . e($ogImage) . '">';
    }

    // Twitter Card
    $out[] = '<meta name="twitter:card" content="summary_large_image">';
    $out[] = '<meta name="twitter:title" content="' . e($title) . '">';
    $out[] = '<meta name="twitter:description" content="' . e($description) . '">';
    if ($ogImage !== '') {
        $out[] = '<meta name="twitter:image" content="' . e($ogImage) . '">';
    }

    // JSON-LD Structured Data
    if (!empty($jsonLdRaw) && is_array($jsonLdRaw)) {
        $schemaList = array_key_exists('@context', $jsonLdRaw) ? [$jsonLdRaw] : $jsonLdRaw;
        foreach ($schemaList as $schemaItem) {
            if (!is_array($schemaItem) || empty($schemaItem)) {
                continue;
            }
            $jsonStr = json_encode(
                $schemaItem,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
            );
            if (is_string($jsonStr) && $jsonStr !== '') {
                $out[] = '<script type="application/ld+json">' . $jsonStr . '</script>';
            }
        }
    }

    // Emit RFC 8288 Link + Vary: Accept headers before any HTML output
    if ($canonical !== '' || !str_starts_with($robots, 'noindex')) {
        seo_emit_agent_headers($canonical !== '' ? $canonical : null, str_starts_with($robots, 'noindex'));
    }

    return implode("\n    ", $out);
}

/**
 * Return sanitized machine-readable business contact & address fields saved in `settings`.
 *
 * @return array{email: string, phone: string, phone_href: string, street: string, city: string, region: string, postal: string, country: string, address_text: string, has_address: bool}
 */
function seo_business_contact_info(): array
{
    $emailRaw = trim((string) setting('contact_email', ''));
    $email = ($emailRaw !== '' && filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) ? $emailRaw : '';

    $phone = trim((string) setting('contact_phone', ''));
    $phoneClean = preg_replace('/[^0-9+]/', '', $phone) ?? '';
    $phoneHref = strlen($phoneClean) >= 7 ? $phoneClean : '';
    if ($phoneHref === '') {
        $phone = '';
    }

    $street = trim((string) setting('business_street', ''));
    $city = trim((string) setting('business_city', ''));
    $region = trim((string) setting('business_region', ''));
    $postal = trim((string) setting('business_postal_code', ''));
    $country = strtoupper(trim((string) setting('business_country', '')));

    $parts = array_values(array_filter([$street, $city, $region, $postal, $country], static fn (string $v): bool => $v !== ''));
    return [
        'email'        => $email,
        'phone'        => $phone,
        'phone_href'   => $phoneHref,
        'street'       => $street,
        'city'         => $city,
        'region'       => $region,
        'postal'       => $postal,
        'country'      => $country,
        'address_text' => implode(', ', $parts),
        'has_address'  => !empty($parts),
    ];
}

/**
 * Build Schema.org Organization JSON-LD for OfferDime with full contact & PostalAddress details when configured.
 *
 * @return array<string, mixed>
 */
function seo_organization_schema(string $siteName): array
{
    $sameAs = [];
    $tgChannel = trim((string) setting('telegram_channel_id', ''));
    if ($tgChannel !== '') {
        if (str_starts_with($tgChannel, 'http://') || str_starts_with($tgChannel, 'https://')) {
            $sameAs[] = $tgChannel;
        } else {
            $handle = ltrim($tgChannel, '@/');
            if ($handle !== '' && preg_match('/^[A-Za-z0-9_]{4,}$/', $handle) === 1) {
                $sameAs[] = 'https://t.me/' . $handle;
            }
        }
    }
    foreach (['social_x_url', 'social_instagram_url', 'social_pinterest_url'] as $socKey) {
        $socUrl = trim((string) setting($socKey, ''));
        if ($socUrl !== '' && (str_starts_with($socUrl, 'https://') || str_starts_with($socUrl, 'http://'))) {
            $sameAs[] = $socUrl;
        }
    }

    $contact = seo_business_contact_info();
    $org = [
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => $siteName,
        'url'      => url(''),
        'logo'     => [
            '@type' => 'ImageObject',
            'url'   => url('assets/img/logo.png'),
        ],
    ];
    if ($contact['email'] !== '') {
        $org['email'] = $contact['email'];
    }
    if ($contact['phone'] !== '') {
        $org['telephone'] = $contact['phone'];
    }
    if ($contact['has_address']) {
        $addr = ['@type' => 'PostalAddress'];
        if ($contact['street'] !== '') {
            $addr['streetAddress'] = $contact['street'];
        }
        if ($contact['city'] !== '') {
            $addr['addressLocality'] = $contact['city'];
        }
        if ($contact['region'] !== '') {
            $addr['addressRegion'] = $contact['region'];
        }
        if ($contact['postal'] !== '') {
            $addr['postalCode'] = $contact['postal'];
        }
        if ($contact['country'] !== '') {
            $addr['addressCountry'] = $contact['country'];
        }
        $org['address'] = $addr;
    }

    $contactPoint = [
        '@type'             => 'ContactPoint',
        'contactType'       => 'customer support',
        'url'               => url('contact.php'),
        'availableLanguage' => ['English', 'Hindi'],
    ];
    if ($contact['email'] !== '') {
        $contactPoint['email'] = $contact['email'];
    }
    if ($contact['phone'] !== '') {
        $contactPoint['telephone'] = $contact['phone'];
    }
    $org['contactPoint'] = $contactPoint;

    if (!empty($sameAs)) {
        $org['sameAs'] = array_values(array_unique($sameAs));
    }

    return $org;
}

/**
 * Build a Schema.org BreadcrumbList JSON-LD array.
 *
 * @param array<int, array{name: string, url?: string}> $items
 * @return array<string, mixed>
 */
function seo_breadcrumb_schema(array $items): array
{
    $list = [];
    $pos = 1;
    foreach ($items as $item) {
        $name = trim((string) ($item['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $entry = [
            '@type'    => 'ListItem',
            'position' => $pos++,
            'name'     => $name,
        ];
        if (!empty($item['url'])) {
            $entry['item'] = (string) $item['url'];
        }
        $list[] = $entry;
    }

    return [
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $list,
    ];
}

/**
 * Build standard hreflang pairs (en-in, en-us, x-default) for paired India & US pages.
 *
 * @return array<string, string>
 */
function seo_hreflang_pairs(string $relativePath = ''): array
{
    $clean = ltrim($relativePath, '/');
    $inUrl = $clean === '' ? url('') : url($clean);
    $usUrl = $clean === '' ? url('us/') : url('us/' . $clean);

    return [
        'en-in'     => $inUrl,
        'en-us'     => $usUrl,
        'x-default' => $inUrl,
    ];
}

/**
 * Build a Schema.org WebSite + SearchAction JSON-LD array for the homepage (IN or US).
 *
 * @return array<string, mixed>
 */
function seo_website_schema(string $siteName, string $country = 'IN'): array
{
    $isUs = strtoupper(trim($country)) === 'US';
    return [
        '@context'        => 'https://schema.org',
        '@type'           => 'WebSite',
        'name'            => $siteName,
        'url'             => $isUs ? url('us/') : url(''),
        'potentialAction' => [
            '@type'       => 'SearchAction',
            'target'      => [
                '@type'       => 'EntryPoint',
                'urlTemplate' => ($isUs ? url('us/search') : url('search')) . '?q={search_term_string}',
            ],
            'query-input' => 'required name=search_term_string',
        ],
    ];
}

/**
 * Build a Schema.org ItemList JSON-LD array for store, category, homepage, or landing pages.
 *
 * @param array<int, array<string, mixed>> $deals
 * @return array<string, mixed>
 */
function seo_itemlist_schema(array $deals, string $listName): array
{
    $items = [];
    $pos = 1;
    foreach (array_slice($deals, 0, 12) as $d) {
        if (empty($d['slug']) || empty($d['title'])) {
            continue;
        }
        $dCountry = strtoupper(trim((string) ($d['country'] ?? 'IN'))) === 'US' ? 'US' : 'IN';
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $pos++,
            'name'     => (string) $d['title'],
            'url'      => deal_url((string) $d['slug'], $dCountry),
        ];
    }

    return [
        '@context'        => 'https://schema.org',
        '@type'           => 'ItemList',
        'name'            => $listName,
        'numberOfItems'   => count($items),
        'itemListElement' => $items,
    ];
}

/**
 * Build dynamic SEO title for a deal page matching high-CTR regional US ($) or India (₹) formulas.
 */
function seo_deal_title(array $deal, string $siteName = 'OfferDime', bool $expired = false): string
{
    $rawTitle = trim((string) ($deal['title'] ?? 'Online Deal'));
    $storeName = trim((string) ($deal['store_name'] ?? 'Store'));
    $country = geo_normalize_country($deal['country'] ?? 'IN');
    $currency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($country))));
    $isUs = ($country === 'US' || $currency === 'USD');
    $price = ($deal['price'] !== null && $deal['price'] !== '') ? (float) $deal['price'] : null;
    $mrp = ($deal['mrp'] !== null && $deal['mrp'] !== '') ? (float) $deal['mrp'] : null;
    $expiredTag = $expired ? ' [Expired]' : '';

    if ($isUs) {
        if ($price !== null && $price > 0) {
            $priceFmt = format_deal_price($price, 'USD', false);
            if ($mrp !== null && $mrp > $price) {
                $pct = (int) round((($mrp - $price) / $mrp) * 100);
                $mrpFmt = format_deal_price($mrp, 'USD', false);
                return "{$rawTitle} for {$priceFmt} (Reg. {$mrpFmt}, Save {$pct}%) at {$storeName}{$expiredTag} | {$siteName}";
            }
            return "{$rawTitle} for {$priceFmt} at {$storeName}{$expiredTag} | {$siteName}";
        }
        return "{$rawTitle} ({$storeName} Promo & Offer){$expiredTag} | {$siteName}";
    }

    if ($price !== null && $price > 0) {
        $priceFmt = format_rupees($price);
        if ($mrp !== null && $mrp > $price) {
            $pct = (int) round((($mrp - $price) / $mrp) * 100);
            $mrpFmt = format_rupees($mrp);
            return "{$rawTitle} at ₹{$priceFmt} ({$pct}% Off, MRP ₹{$mrpFmt}) - {$storeName}{$expiredTag} | {$siteName}";
        }
        return "{$rawTitle} at ₹{$priceFmt} - {$storeName} Deal{$expiredTag} | {$siteName}";
    }

    return "{$rawTitle} ({$storeName} Offer) - Details & Coupon{$expiredTag} | {$siteName}";
}

/**
 * Build Schema.org Product + Regional Offer (INR / USD) JSON-LD for priced deals,
 * or WebPage + promotional Offer (without bogus 0.00 price) for percent/coupon deals.
 *
 * @param array<int, array<string, mixed>> $dealImages
 * @param array<string, int> $engagement Optional keys: working_count, not_working_count, comment_count, heat
 * @return array<string, mixed>
 */
function seo_product_schema(
    array $deal,
    array $dealImages,
    string $canonicalUrl,
    string $description,
    bool $expired,
    array $engagement = []
): array {
    $imageUrls = [];
    if (!empty($dealImages)) {
        $imageUrls = array_values(array_map(static fn (array $img): string => url((string) $img['image_path']), $dealImages));
    } elseif (!empty($deal['image'])) {
        $imageUrls = [url((string) $deal['image'])];
    }

    $hasNumericPrice = ($deal['price'] !== null && $deal['price'] !== '' && is_numeric($deal['price']));
    $numericPrice = $hasNumericPrice ? max(0.0, (float) $deal['price']) : null;
    $titleLower = strtolower((string) ($deal['title'] ?? ''));
    $catSlugLower = strtolower((string) ($deal['category_slug'] ?? ''));
    $isExplicitFreebie = ($numericPrice !== null && $numericPrice <= 0.0 && ($catSlugLower === 'freebies' || str_contains($titleLower, 'free')));
    $emitPricedProduct = ($numericPrice !== null && ($numericPrice > 0.0 || $isExplicitFreebie));

    $currency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($deal['country'] ?? 'IN')))) === 'USD' ? 'USD' : 'INR';
    $validUntil = date('Y-m-d', strtotime('+30 days'));
    if (!empty($deal['expires_at'])) {
        $expTs = strtotime((string) $deal['expires_at']);
        if ($expTs !== false) {
            $validUntil = date('Y-m-d', $expTs);
        }
    }

    $offer = [
        '@type'           => 'Offer',
        'priceCurrency'   => $currency,
        'availability'    => $expired ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock',
        'itemCondition'   => 'https://schema.org/NewCondition',
        'url'             => $canonicalUrl,
        'priceValidUntil' => $validUntil,
    ];
    if (!empty($deal['store_name'])) {
        $offer['seller'] = [
            '@type' => 'Organization',
            'name'  => (string) $deal['store_name'],
        ];
    }

    $workingCount = max(0, (int) ($engagement['working_count'] ?? 0));
    $notWorkingCount = max(0, (int) ($engagement['not_working_count'] ?? 0));
    $totalFeedback = $workingCount + $notWorkingCount;

    if (!$emitPricedProduct) {
        $offer['description'] = seo_truncate_text($description, 155);
        $webSchema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'WebPage',
            'name'        => (string) ($deal['title'] ?? ''),
            'description' => $description,
            'url'         => $canonicalUrl,
            'mainEntity'  => $offer,
        ];
        if (!empty($imageUrls[0])) {
            $webSchema['primaryImageOfPage'] = [
                '@type' => 'ImageObject',
                'url'   => $imageUrls[0],
            ];
        }
        return $webSchema;
    }

    $offer['price'] = number_format((float) $numericPrice, 2, '.', '');
    $schema = [
        '@context'    => 'https://schema.org',
        '@type'       => 'Product',
        'name'        => (string) ($deal['title'] ?? ''),
        'description' => $description,
        'url'         => $canonicalUrl,
        'sku'         => 'OD-' . (int) ($deal['id'] ?? 0),
    ];
    if (!empty($imageUrls)) {
        $schema['image'] = $imageUrls;
    }
    if (!empty($deal['category_name'])) {
        $schema['category'] = (string) $deal['category_name'];
    }
    if (!empty($deal['store_name'])) {
        $schema['brand'] = [
            '@type' => 'Brand',
            'name'  => (string) $deal['store_name'],
        ];
    }
    $schema['offers'] = $offer;

    if ($totalFeedback >= 2 && $workingCount > 0) {
        $ratio = $workingCount / $totalFeedback;
        $ratingVal = round(max(1.0, min(5.0, 1.0 + 4.0 * $ratio)), 1);
        $schema['aggregateRating'] = [
            '@type'       => 'AggregateRating',
            'ratingValue' => (string) $ratingVal,
            'bestRating'  => '5',
            'worstRating' => '1',
            'ratingCount' => (string) $totalFeedback,
        ];
    }

    return $schema;
}

/**
 * Generate a unique 45-75 word regional buyer summary paragraph (US USD vs India INR).
 */
function seo_deal_summary_text(array $deal, string $siteName = 'OfferDime'): string
{
    $country = geo_normalize_country($deal['country'] ?? 'IN');
    $currency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($country))));
    $isUs = ($country === 'US' || $currency === 'USD');

    $title = trim((string) ($deal['title'] ?? 'this product'));
    $storeName = trim((string) ($deal['store_name'] ?? ($isUs ? 'this US retailer' : 'this Indian retailer')));
    $catName = trim((string) ($deal['category_name'] ?? 'shopping'));
    $price = ($deal['price'] !== null && $deal['price'] !== '') ? (float) $deal['price'] : null;
    $mrp = ($deal['mrp'] !== null && $deal['mrp'] !== '') ? (float) $deal['mrp'] : null;
    $coupon = trim((string) ($deal['coupon_code'] ?? ''));

    if ($isUs) {
        if ($price !== null && $price <= 0) {
            $savingsClause = "is available as a verified special promotion at {$storeName}";
        } elseif ($price !== null && $mrp !== null && $mrp > $price) {
            $saved = $mrp - $price;
            $pct = (int) round(($saved / $mrp) * 100);
            $savingsClause = "is marked down at {$storeName} to " . format_deal_price($price, 'USD', false) . ' (Reg. ' . format_deal_price($mrp, 'USD', false) . ", Save " . format_deal_price($saved, 'USD', false) . " / {$pct}% off)";
        } elseif ($price !== null && $price > 0) {
            $savingsClause = "is currently live at {$storeName} for " . format_deal_price($price, 'USD', false);
        } else {
            $savingsClause = "is live at {$storeName} with limited-time promotional savings";
        }

        $checkoutTip = $coupon !== ''
            ? " Enter promo code {$coupon} during checkout and check eligible credit card cashback, Prime shipping, or store rewards."
            : " Check {$storeName} cart rebates, store pickup availability, and cashback rewards before checkout.";

        return "Looking for a verified {$catName} deal in the United States? {$title} {$savingsClause}.{$checkoutTip} Tracked daily on {$siteName} while supplies last.";
    }

    if ($price !== null && $price <= 0) {
        $savingsClause = "is available as a verified special offer on {$storeName}";
    } elseif ($price !== null && $mrp !== null && $mrp > $price) {
        $saved = $mrp - $price;
        $pct = (int) round(($saved / $mrp) * 100);
        $savingsClause = "is currently discounted on {$storeName} to ₹" . format_rupees($price) . " against its regular MRP of ₹" . format_rupees($mrp) . ", helping shoppers save flat ₹" . format_rupees($saved) . " ({$pct}% off)";
    } elseif ($price !== null && $price > 0) {
        $savingsClause = "is currently live on {$storeName} at an offer price of ₹" . format_rupees($price);
    } else {
        $savingsClause = "is live on {$storeName} with limited-time promotional savings";
    }

    $checkoutTip = $coupon !== ''
        ? " Apply coupon code {$coupon} at checkout and check eligible SBI, HDFC, ICICI, Axis Bank cards or UPI cashback offers for extra savings."
        : " Look for additional SBI, HDFC, ICICI, or Axis Bank card instant discounts and UPI cashback offers during {$storeName} checkout.";

    return "Looking for a verified {$catName} deal in India? {$title} {$savingsClause}.{$checkoutTip} Tracked daily by the {$siteName} community before stock runs out or prices revert.";
}

/**
 * Generate a concise SEO buying & coupon guide paragraph for Store pages (IN or US).
 */
function seo_store_guide_text(array $store, int $totalDeals, string $siteName = 'OfferDime', string $country = 'IN'): string
{
    $storeName = trim((string) ($store['name'] ?? 'Store'));
    $monthYear = date('F Y');
    $countTxt = $totalDeals > 0 ? "{$totalDeals} active offers & price drops" : 'the latest verified offers';

    if (geo_normalize_country($country) === 'US') {
        return "Save more at {$storeName} USA in {$monthYear} with {$countTxt} curated on {$siteName}. Combine verified {$storeName} promo codes, Rollbacks, and limited-time Markdown deals before stock sells out.";
    }

    return "Save more on {$storeName} India in {$monthYear} with {$countTxt} curated on {$siteName}. Combine verified {$storeName} promo codes with instant HDFC, ICICI, SBI, and Axis Bank card discounts or UPI cashback before limited-time stocks sell out.";
}

/**
 * Generate store-specific FAQ pairs for Store landing pages & FAQPage schema (IN or US).
 *
 * @return array<int, array{q: string, a: string}>
 */
function seo_store_faqs(array $store, string $siteName = 'OfferDime', string $country = 'IN'): array
{
    $storeName = trim((string) ($store['name'] ?? 'Store'));
    $domain = trim((string) ($store['domain'] ?? ''));

    if (geo_normalize_country($country) === 'US') {
        return [
            [
                'q' => "How do I save extra at {$storeName} US today?",
                'a' => "Check verified {$storeName} deals and promo codes on {$siteName}, and stack digital store coupons or credit card rewards at checkout on {$domain}.",
            ],
            [
                'q' => "Are {$storeName} promo codes and markdowns verified?",
                'a' => "Yes. Every {$storeName} deal undergoes merchant link verification and community Working / Not Working voting so US shoppers see active discounts.",
            ],
            [
                'q' => "What happens when a {$storeName} US deal expires?",
                'a' => "Expired offers stay accessible with a clear Expired notice while {$siteName} displays active {$storeName} alternatives right below.",
            ],
        ];
    }

    return [
        [
            'q' => "How to get extra bank & UPI discount on {$storeName} India?",
            'a' => "Check active {$storeName} deals listed on {$siteName} and apply eligible HDFC, ICICI, SBI, or Axis Bank credit/debit card instant discounts or UPI cashback at checkout on {$domain}.",
        ],
        [
            'q' => "Are {$storeName} coupon codes and deals on {$siteName} verified?",
            'a' => "Yes. Every {$storeName} deal undergoes automated merchant link checks and community Working / Not Working voting so Indian shoppers see genuine savings.",
        ],
        [
            'q' => "How frequently are {$storeName} loot deals and offers updated?",
            'a' => "{$storeName} offers, flash sale drops, and promo codes are synced continuously throughout the day to surface active price drops quickly.",
        ],
        [
            'q' => "What should I do if a {$storeName} deal shows expired?",
            'a' => "When an offer expires, {$siteName} keeps the page live with similar active {$storeName} and category alternatives right below so you can grab the next best price.",
        ],
    ];
}

/**
 * Generate a concise buying guide paragraph for Category pages (IN or US).
 */
function seo_category_guide_text(array $category, int $totalDeals, string $siteName = 'OfferDime', string $country = 'IN'): string
{
    $catName = trim((string) ($category['name'] ?? 'Deals'));
    $monthYear = date('F Y');
    $countNote = $totalDeals > 0 ? "{$totalDeals} community-vetted {$catName} offers" : "latest {$catName} offers";

    if (geo_normalize_country($country) === 'US') {
        return "Compare {$countNote} in the US for {$monthYear} across Amazon.com, Walmart, Target, Best Buy, and Costco on {$siteName}. Track daily markdowns, $ savings, and verified promo codes in one feed.";
    }

    return "Compare {$countNote} in India for {$monthYear} across Amazon India, Flipkart, Myntra, Ajio, and leading Indian brands on {$siteName}. Spot genuine ₹ price drops, bank card offers, and working coupon codes in one clean feed.";
}

/**
 * Generate category-specific regional FAQs & FAQPage schema.
 *
 * @return array<int, array{q: string, a: string}>
 */
function seo_category_faqs(array $category, string $siteName = 'OfferDime', string $country = 'IN'): array
{
    $catName = trim((string) ($category['name'] ?? 'Deals'));

    if (geo_normalize_country($country) === 'US') {
        return [
            [
                'q' => "Where can I find the best {$catName} deals in the US today?",
                'a' => "{$siteName} curates live {$catName} price drops, Rollbacks, clearance steals, and coupon codes from Amazon US, Walmart, Target, Best Buy, and major US retailers.",
            ],
            [
                'q' => "How often are {$catName} US prices updated?",
                'a' => "Our automated deal feed refreshes multiple times daily so expired markdowns are flagged quickly and fresh price drops rise to the top.",
            ],
            [
                'q' => "Are expired {$catName} deals deleted?",
                'a' => "Expired deals are marked clearly while {$siteName} automatically recommends live {$catName} alternatives at similar prices.",
            ],
        ];
    }

    return [
        [
            'q' => "Where can I find the best {$catName} deals in India today?",
            'a' => "{$siteName} aggregates live {$catName} price drops, flash discounts, and promo codes from Amazon India, Flipkart, Myntra, Ajio, and 100+ Top Indian Brands.",
        ],
        [
            'q' => "How do I save extra on {$catName} purchases with Indian bank cards?",
            'a' => "Most festive and weekend {$catName} offers stack with 10% instant bank discounts on SBI, HDFC, ICICI, or Axis Bank cards as well as No-Cost EMI and UPI rewards.",
        ],
        [
            'q' => "Are expired {$catName} deals removed or replaced?",
            'a' => "Expired deals are clearly marked with an Expired banner while {$siteName} immediately recommends active {$catName} alternatives at similar budgets.",
        ],
    ];
}

/**
 * Build a Schema.org FAQPage JSON-LD array from Q&A pairs.
 *
 * @param array<int, array{q: string, a: string}> $faqs
 * @return array<string, mixed>
 */
function seo_faq_schema(array $faqs): array
{
    $entities = [];
    foreach ($faqs as $faq) {
        $entities[] = [
            '@type'          => 'Question',
            'name'           => $faq['q'],
            'acceptedAnswer' => [
                '@type' => 'Answer',
                'text'  => $faq['a'],
            ],
        ];
    }

    return [
        '@context'   => 'https://schema.org',
        '@type'      => 'FAQPage',
        'mainEntity' => $entities,
    ];
}

/**
 * Evergreen programmatic landing pages for both India (INR ₹) and US (USD $).
 * URLs stay completely year-free while titles & H1s update dynamically with current year/month.
 *
 * @return array{combos: array<string, array<string, mixed>>, sales: array<string, array<string, mixed>>}
 */
function seo_programmatic_hubs(string $country = 'IN'): array
{
    $curYear = date('Y');
    $curMonthYear = date('F Y');

    if (geo_normalize_country($country) === 'US') {
        return [
            'combos' => [
                'under-10' => [
                    'title'     => "Best Deals Under $10 in the US ({$curMonthYear})",
                    'h1'        => 'Best US Deals & Stocking Stuffers Under $10',
                    'desc'      => "Shop verified US deals, household finds & everyday steals under $10 across Amazon, Walmart, Target & Dollar Deals in {$curMonthYear}.",
                    'max_price' => 10,
                ],
                'under-25' => [
                    'title'     => "Best Deals Under $25 in the US ({$curMonthYear})",
                    'h1'        => 'Best US Gadgets, Gifts & Steals Under $25',
                    'desc'      => "Discover top-rated US deals under $25 on electronics, accessories, beauty & home essentials curated daily on OfferDime.",
                    'max_price' => 25,
                ],
                'under-50' => [
                    'title'     => "Best Tech & Home Deals Under $50 ({$curMonthYear})",
                    'h1'        => 'Best Tech, Kitchen & Apparel Deals Under $50',
                    'desc'      => "Explore verified markdowns under $50 across Amazon US, Walmart, Target, Best Buy & Costco in {$curMonthYear}.",
                    'max_price' => 50,
                ],
                'under-100' => [
                    'title'     => "Best Electronics Under $100 in the US ({$curMonthYear})",
                    'h1'        => 'Best Electronics, Audio & Gear Under $100',
                    'desc'      => "Save on headphones, smart home gear, laptops & gaming peripherals under $100 across leading US retailers.",
                    'max_price' => 100,
                ],
                'amazon-us-electronics' => [
                    'title'      => "Amazon US Electronics Deals & Promo Codes ({$curMonthYear})",
                    'h1'         => 'Amazon US Electronics & Tech Deals',
                    'desc'       => 'Track the latest Amazon.com electronics Lightning Deals, Apple/Samsung markdowns, and clipped coupon offers.',
                    'store_slug' => 'amazon-us',
                    'cat_slug'   => 'electronics',
                ],
                'walmart-electronics' => [
                    'title'      => "Walmart Electronics Rollbacks & Deals ({$curMonthYear})",
                    'h1'         => 'Walmart Electronics Rollbacks & Clearance Deals',
                    'desc'       => 'Browse verified Walmart TV, laptop, gaming, and smart home Rollbacks curated daily.',
                    'store_slug' => 'walmart',
                    'cat_slug'   => 'electronics',
                ],
                'best-buy-laptops' => [
                    'title'      => "Best Buy Laptop Deals & Daily Drops ({$curMonthYear})",
                    'h1'         => 'Best Buy Laptop, MacBook & PC Deals',
                    'desc'       => 'Find Best Buy Deal of the Day discounts on Windows notebooks, MacBooks, and student laptops.',
                    'store_slug' => 'best-buy',
                    'cat_slug'   => 'electronics',
                    'keyword'    => 'laptop',
                ],
                'target-home' => [
                    'title'      => "Target Home & Kitchen Circle Deals ({$curMonthYear})",
                    'h1'         => 'Target Home, Kitchen & Appliance Deals',
                    'desc'       => 'Shop Target Circle offers, home decor markdowns, and kitchen appliance steals updated daily.',
                    'store_slug' => 'target',
                    'cat_slug'   => 'home-appliances',
                ],
                'amazon-lightning-deals' => [
                    'title'      => "Amazon US Lightning Deals & Today's Price Drops ({$curMonthYear})",
                    'h1'         => "Amazon US Lightning Deals & Today's Offers",
                    'desc'       => "Track live Amazon.com Lightning Deals, clipped coupons, and Prime price drops updated continuously in {$curMonthYear}.",
                    'store_slug' => 'amazon-us',
                ],
                'laptop-deals-under-500' => [
                    'title'     => "Best US Laptop Deals Under $500 ({$curMonthYear})",
                    'h1'        => 'Best Laptop & Chromebook Deals Under $500',
                    'desc'      => 'Compare student, business, and everyday laptop markdowns under $500 at Best Buy, Amazon US, Walmart, and Dell.',
                    'cat_slug'  => 'electronics',
                    'max_price' => 500,
                    'keyword'   => 'laptop',
                ],
                'apple-airpods-deals' => [
                    'title'     => "Best Apple AirPods Deals & Discounts US ({$curMonthYear})",
                    'h1'        => 'Apple AirPods & Audio Deals in the US',
                    'desc'      => 'Find lowest US prices on AirPods Pro, AirPods Max, and Beats audio across Amazon, Walmart, Target, and Best Buy.',
                    'keyword'   => 'airpods',
                ],
                'best-buy-deal-of-the-day' => [
                    'title'      => "Best Buy Deal of the Day & Tech Clearance ({$curMonthYear})",
                    'h1'         => 'Best Buy Deal of the Day & Tech Offers',
                    'desc'       => 'Shop curated Best Buy US daily tech drops, gaming gear, 4K TVs, and My Best Buy member markdowns.',
                    'store_slug' => 'best-buy',
                ],
                'target-promo-codes' => [
                    'title'      => "Target Promo Codes & Circle Clearance Deals ({$curMonthYear})",
                    'h1'         => 'Target Promo Codes, Circle Offers & Markdowns',
                    'desc'       => 'Save with Target Circle coupons, RedCard 5% rewards, and daily clearance drops on home, beauty & electronics.',
                    'store_slug' => 'target',
                ],
            ],
            'sales' => [
                'black-friday-deals' => [
                    'title' => "Best Black Friday {$curYear} Deals, Doorbusters & Promo Codes (US)",
                    'h1'    => "Black Friday {$curYear} US Deals & Doorbusters",
                    'desc'  => "Shop top Black Friday {$curYear} US doorbusters across Amazon, Walmart, Target, Best Buy & Costco updated live.",
                ],
                'cyber-monday-deals' => [
                    'title' => "Cyber Monday {$curYear} Tech, Laptop & Online Deals (US)",
                    'h1'    => "Cyber Monday {$curYear} Best US Tech Deals",
                    'desc'  => "Track verified Cyber Monday {$curYear} laptop, TV, headphones, and online-only promo code savings across US stores.",
                ],
                'amazon-prime-day-deals' => [
                    'title'      => "Amazon Prime Day {$curYear} US Deals & Lightning Discounts",
                    'h1'         => "Amazon Prime Day {$curYear} Top US Deals",
                    'desc'       => "Compare the best Amazon Prime Day {$curYear} US electronics, smart home, and Apple markdowns updated live.",
                    'store_slug' => 'amazon-us',
                ],
                'labor-day-sales' => [
                    'title' => "Labor Day {$curYear} US Mattress, Home & Appliance Sales",
                    'h1'    => "Labor Day {$curYear} Best US Sales",
                    'desc'  => "Discover Labor Day {$curYear} clearance deals on appliances, patio furniture, tech & apparel across top US stores.",
                ],
                'back-to-school-deals' => [
                    'title' => "Back to School {$curYear} Student Laptop & Supply Deals (US)",
                    'h1'    => "Back to School {$curYear} US Tech & Dorm Deals",
                    'desc'  => "Save on student laptops, dorm essentials, backpacks & tablets with Back to School {$curYear} US offers.",
                ],
                'christmas-gift-deals' => [
                    'title' => "Christmas {$curYear} Gift Deals & Holiday Steals (US)",
                    'h1'    => "Christmas {$curYear} Holiday Gift Deals (US)",
                    'desc'  => "Browse trending Christmas {$curYear} gift markdowns, toy deals & stocking stuffers across Walmart, Amazon, and Target.",
                ],
            ],
        ];
    }

    return [
        'combos' => [
            'under-499' => [
                'title'     => "Best Deals Under ₹499 in India ({$curMonthYear})",
                'h1'        => 'Best Online Deals & Loot Offers Under ₹499',
                'desc'      => "Shop verified budget deals and daily essentials under ₹499 across Amazon India, Flipkart, Meesho, Ajio & Myntra in {$curMonthYear}.",
                'max_price' => 499,
            ],
            'under-999' => [
                'title'     => "Best Deals & Gadgets Under ₹999 in India ({$curMonthYear})",
                'h1'        => 'Best Deals, Gadgets & Fashion Under ₹999',
                'desc'      => "Discover top-rated ₹999 store deals, earbuds, apparel & accessories from Amazon, Flipkart, boAt & Noise in {$curMonthYear}.",
                'max_price' => 999,
            ],
            'under-1999' => [
                'title'     => "Best Electronics & Fashion Deals Under ₹1,999 ({$curMonthYear})",
                'h1'        => 'Top Offers & Price Drops Under ₹1,999',
                'desc'      => "Explore verified electronics, footwear, smartwatches & beauty deals under ₹1,999 across Top 100 Indian Brands.",
                'max_price' => 1999,
            ],
            'under-4999' => [
                'title'     => "Best Value Deals Under ₹4,999 in India ({$curMonthYear})",
                'h1'        => 'Best Electronics & Home Deals Under ₹4,999',
                'desc'      => "Grab top discounts on home appliances, audio gear, watches & lifestyle essentials under ₹4,999 on OfferDime.",
                'max_price' => 4999,
            ],
            'amazon-mobiles' => [
                'title'      => "Amazon India Mobile Deals & Offers ({$curMonthYear})",
                'h1'         => 'Amazon India Mobile Deals & Smartphone Offers',
                'desc'       => 'Find the latest Amazon India smartphone price drops, 5G mobile offers, SBI/ICICI bank discounts, and exchange deals updated daily.',
                'store_slug' => 'amazon',
                'cat_slug'   => 'mobiles',
            ],
            'flipkart-laptops' => [
                'title'      => "Flipkart Laptop Deals & Offers ({$curMonthYear})",
                'h1'         => 'Flipkart Laptop & Electronics Deals',
                'desc'       => 'Browse verified Flipkart laptop offers, student & gaming notebook discounts with instant Axis/ICICI bank card savings.',
                'store_slug' => 'flipkart',
                'cat_slug'   => 'electronics',
                'keyword'    => 'laptop',
            ],
            'myntra-shoes' => [
                'title'      => "Myntra Shoes & Sneakers Deals ({$curMonthYear})",
                'h1'         => 'Myntra Shoes, Sneakers & Footwear Offers',
                'desc'       => 'Shop Myntra footwear discounts, Puma/Adidas/Nike running shoe offers, and coupon codes curated by OfferDime.',
                'store_slug' => 'myntra',
                'cat_slug'   => 'fashion',
                'keyword'    => 'shoe',
            ],
            'earbuds-under-999' => [
                'title'     => "Best TWS Earbuds Under ₹999 in India ({$curMonthYear})",
                'h1'        => 'Best Wireless Earbuds Under ₹999',
                'desc'      => 'Compare the best Bluetooth earbuds and TWS deals under ₹999 from Amazon, Flipkart, boAt, Realme, and Noise.',
                'cat_slug'  => 'electronics',
                'max_price' => 999,
                'keyword'   => 'earbud',
            ],
            'smartphones-under-15000' => [
                'title'     => "Best 5G Smartphones Under ₹15,000 ({$curMonthYear})",
                'h1'        => 'Best 5G Smartphones Under ₹15,000 in India',
                'desc'      => 'Discover top-rated 5G smartphones under ₹15,000 across Amazon India, Flipkart, Samsung, Realme, and Xiaomi.',
                'cat_slug'  => 'mobiles',
                'max_price' => 15000,
            ],
            'amazon-bank-offers' => [
                'title'      => "Amazon India Bank Offers, SBI & ICICI Card Deals ({$curMonthYear})",
                'h1'         => 'Amazon India Bank Offers & Card Discounts',
                'desc'       => 'Save an extra 10% instant discount on Amazon India with SBI, ICICI, HDFC, and Amazon Pay ICICI bank card offers.',
                'store_slug' => 'amazon',
            ],
            'flipkart-loot-deals-today' => [
                'title'      => "Flipkart Loot Deals Today & Flash Drops ({$curMonthYear})",
                'h1'         => 'Flipkart Loot Deals & Today’s Price Drops',
                'desc'       => 'Grab live Flipkart loot offers, SuperCoins discounts, and Axis/HDFC card markdowns updated throughout the day.',
                'store_slug' => 'flipkart',
            ],
            'best-5g-phones-under-15000' => [
                'title'     => "Best 5G Phones Under ₹15,000 India ({$curMonthYear})",
                'h1'        => 'Best 5G Phones Under ₹15,000 in India',
                'desc'      => 'Compare budget 5G phones under ₹15,000 from Realme, Motorola, Samsung, iQOO, and Redmi with bank discounts.',
                'cat_slug'  => 'mobiles',
                'max_price' => 15000,
            ],
            'laptops-under-50000' => [
                'title'     => "Best Laptops Under ₹50,000 India ({$curMonthYear})",
                'h1'        => 'Best Student & Coding Laptops Under ₹50,000',
                'desc'      => 'Browse verified laptop deals under ₹50,000 from HP, Lenovo, Asus, Dell, and Acer on Amazon India & Flipkart.',
                'cat_slug'  => 'electronics',
                'max_price' => 50000,
                'keyword'   => 'laptop',
            ],
            'smartwatches-under-2000' => [
                'title'     => "Best AMOLED Smartwatches Under ₹2,000 ({$curMonthYear})",
                'h1'        => 'Best Smartwatches & Fitness Bands Under ₹2,000',
                'desc'      => 'Shop Bluetooth calling AMOLED smartwatches under ₹2,000 from Noise, boAt, Fire-Boltt, and Fastrack.',
                'max_price' => 2000,
                'keyword'   => 'watch',
            ],
            'flight-coupon-codes' => [
                'title'    => "Flight Coupon Codes & Travel Deals India ({$curMonthYear})",
                'h1'       => 'Domestic & International Flight Coupon Codes India',
                'desc'     => 'Save on flight bookings with verified Air India, MakeMyTrip, Goibibo, Cleartrip, and Yatra bank promo codes.',
                'cat_slug' => 'travel',
            ],
        ],
        'sales' => [
            'amazon-great-indian-festival' => [
                'title'      => "Amazon Great Indian Festival {$curYear} Deals & Bank Offers",
                'h1'         => "Amazon Great Indian Festival {$curYear} Live Deals",
                'desc'       => "Track Amazon Great Indian Festival {$curYear} loot deals, lightning price drops, and SBI/ICICI bank card offers in real time.",
                'store_slug' => 'amazon',
            ],
            'flipkart-big-billion-days' => [
                'title'      => "Flipkart Big Billion Days {$curYear} Deals & Price Drops",
                'h1'         => "Flipkart Big Billion Days {$curYear} Best Deals",
                'desc'       => "Grab verified Flipkart Big Billion Days {$curYear} smartphone, laptop, and fashion offers with Axis & ICICI card discounts.",
                'store_slug' => 'flipkart',
            ],
            'myntra-end-of-reason-sale' => [
                'title'      => "Myntra End of Reason Sale {$curYear} (EORS) Deals & Coupons",
                'h1'         => "Myntra End of Reason Sale {$curYear} Deals",
                'desc'       => "Save up to 80% during Myntra End of Reason Sale {$curYear} with curated apparel, footwear, and beauty coupon codes.",
                'store_slug' => 'myntra',
            ],
            'ajio-big-bold-sale' => [
                'title'      => "Ajio Big Bold Sale {$curYear} Offers & Coupon Codes",
                'h1'         => "Ajio Big Bold Sale {$curYear} Live Offers",
                'desc'       => "Shop the hottest Ajio Big Bold Sale {$curYear} discounts on sneakers, ethnic wear, sunglasses, and top fashion brands.",
                'store_slug' => 'ajio',
            ],
        ],
    ];
}

/**
 * Dynamically resolve either a curated hub or valid /deals/under-<price> or /deals/<store>-<category> page.
 *
 * @return array<string, mixed>|null
 */
function seo_resolve_programmatic_hub(PDO $pdo, string $slug, bool $isSaleHub = false, string $country = 'IN'): ?array
{
    $normCountry = geo_normalize_country($country);
    $isUs = ($normCountry === 'US');
    $hubs = seo_programmatic_hubs($normCountry);
    $pool = $isSaleHub ? $hubs['sales'] : $hubs['combos'];
    if (isset($pool[$slug])) {
        $entry = $pool[$slug];
        $entry['is_dynamic'] = false;
        return $entry;
    }
    if ($isSaleHub || $slug === '') {
        return null;
    }

    $curMonthYear = date('F Y');

    // Dynamic /deals/under-<amount> or /us/deals/under-<amount>
    if (preg_match('/^under-(\d{1,6})$/', $slug, $m)) {
        $amt = (int) $m[1];
        $minAmt = $isUs ? 5 : 99;
        $maxAmt = $isUs ? 5000 : 100000;
        if ($amt >= $minAmt && $amt <= $maxAmt) {
            $fmt = number_format($amt);
            if ($isUs) {
                return [
                    'title'      => "Best Online Deals Under \${$fmt} in the US ({$curMonthYear})",
                    'h1'         => "Best Verified US Deals Under \${$fmt}",
                    'desc'       => "Browse live US deals and price drops under \${$fmt} across Amazon, Walmart, Target & Best Buy on OfferDime.",
                    'max_price'  => $amt,
                    'is_dynamic' => true,
                ];
            }
            return [
                'title'      => "Best Online Deals Under ₹{$fmt} in India ({$curMonthYear})",
                'h1'         => "Best Verified Deals Under ₹{$fmt}",
                'desc'       => "Browse live Indian shopping deals and price drops priced under ₹{$fmt} across Top Brands on OfferDime.",
                'max_price'  => $amt,
                'is_dynamic' => true,
            ];
        }
    }

    // Dynamic /deals/<store-slug>-<category-slug> or /us/deals/<store-slug>-<category-slug>
    $stores = get_stores();
    $cats = get_categories();
    foreach ($cats as $cat) {
        $catSlug = (string) $cat['slug'];
        $suffix = '-' . $catSlug;
        if (str_ends_with($slug, $suffix)) {
            $storePart = substr($slug, 0, strlen($slug) - strlen($suffix));
            foreach ($stores as $st) {
                if ((string) $st['slug'] === $storePart) {
                    $stName = (string) $st['name'];
                    $catName = (string) $cat['name'];
                    $regionLabel = $isUs ? 'the US' : 'India';
                    return [
                        'title'      => "{$stName} {$catName} Deals & Coupons ({$curMonthYear})",
                        'h1'         => "{$stName} {$catName} Deals & Offers",
                        'desc'       => "Compare the latest {$stName} {$catName} offers, markdowns, and promo codes in {$regionLabel} on OfferDime.",
                        'store_slug' => $storePart,
                        'cat_slug'   => $catSlug,
                        'is_dynamic' => true,
                    ];
                }
            }
        }
    }

    return null;
}

/**
 * Build shared SQL WHERE fragments and positional parameters for a programmatic deal hub.
 *
 * @return array{where_sql: string, params: array<int, mixed>}
 */
function seo_hub_query_parts(array $hub, string $country = 'IN'): array
{
    $normCountry = geo_normalize_country($country);
    $where = ["d.status IN ('approved', 'expired')", 'd.country = ?'];
    $params = [$normCountry];

    if (!empty($hub['store_slug'])) {
        $where[] = 's.slug = ?';
        $params[] = (string) $hub['store_slug'];
    }
    if (!empty($hub['cat_slug'])) {
        $where[] = 'c.slug = ?';
        $params[] = (string) $hub['cat_slug'];
    }
    if (!empty($hub['max_price'])) {
        $where[] = 'd.price IS NOT NULL AND d.price > 0 AND d.price <= ?';
        $params[] = (float) $hub['max_price'];
    }
    if (!empty($hub['keyword'])) {
        $where[] = '(d.title LIKE ? OR d.description LIKE ?)';
        $kw = '%' . (string) $hub['keyword'] . '%';
        $params[] = $kw;
        $params[] = $kw;
    }

    return [
        'where_sql' => implode(' AND ', $where),
        'params'    => $params,
    ];
}

/**
 * Count exact matching indexed deals for a programmatic hub (keeps sitemaps free of noindex empty hubs).
 */
function seo_hub_deal_count(PDO $pdo, array $hub, string $country = 'IN'): int
{
    $q = seo_hub_query_parts($hub, $country);
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         WHERE {$q['where_sql']}"
    );
    $stmt->execute($q['params']);
    return (int) $stmt->fetchColumn();
}

/**
 * Generate structured, non-boilerplate buyer insights and how-to steps for a deal page.
 *
 * @return array{highlights: array<int, array{label: string, value: string}>, steps: string[], combo_url: string, combo_label: string, bracket_url: string, bracket_label: string}
 */
function seo_deal_highlights(array $deal, int $workingCount = 0, int $notWorkingCount = 0): array
{
    $country = geo_normalize_country($deal['country'] ?? 'IN');
    $currency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($country))));
    $isUs = ($country === 'US' || $currency === 'USD');

    $storeName = trim((string) ($deal['store_name'] ?? ($isUs ? 'Retailer' : 'Store')));
    $storeSlug = trim((string) ($deal['store_slug'] ?? ''));
    $catName = trim((string) ($deal['category_name'] ?? 'Shopping'));
    $catSlug = trim((string) ($deal['category_slug'] ?? ''));
    $coupon = trim((string) ($deal['coupon_code'] ?? ''));
    $price = ($deal['price'] !== null && $deal['price'] !== '' && is_numeric($deal['price'])) ? (float) $deal['price'] : null;
    $mrp = ($deal['mrp'] !== null && $deal['mrp'] !== '' && is_numeric($deal['mrp'])) ? (float) $deal['mrp'] : null;

    $highlights = [];
    if ($price !== null && $price > 0 && $mrp !== null && $mrp > $price) {
        $saved = $mrp - $price;
        $pct = (int) round(($saved / $mrp) * 100);
        $savedFmt = $isUs ? format_deal_price($saved, 'USD', false) : ('₹' . format_rupees($saved));
        $highlights[] = ['label' => 'Direct Savings', 'value' => "Save {$savedFmt} ({$pct}% off regular price)"];
    } elseif ($price !== null && $price > 0) {
        $pFmt = $isUs ? format_deal_price($price, 'USD', false) : ('₹' . format_rupees($price));
        $highlights[] = ['label' => 'Live Offer Price', 'value' => "{$pFmt} at {$storeName}"];
    }

    if ($coupon !== '') {
        $highlights[] = ['label' => 'Promo Code', 'value' => "Apply {$coupon} at checkout"];
    } else {
        $highlights[] = [
            'label' => 'Extra Savings Tip',
            'value' => $isUs
                ? "Stack {$storeName} digital clip coupons or store credit card cashback"
                : 'Check SBI, HDFC, ICICI, Axis Bank instant card discount or UPI offers',
        ];
    }

    $totalFb = $workingCount + $notWorkingCount;
    if ($totalFb > 0) {
        $highlights[] = [
            'label' => 'Community Check',
            'value' => "{$workingCount} verified working" . ($notWorkingCount > 0 ? " ({$notWorkingCount} expired reports)" : ''),
        ];
    } elseif (!empty($deal['created_at'])) {
        $highlights[] = ['label' => 'Offer Tracking', 'value' => 'Updated ' . date('d M Y, h:i A', strtotime((string) $deal['created_at']))];
    }

    $steps = [
        "Click \"Get Deal\" to open the verified {$storeName} offer page.",
        $coupon !== ''
            ? "Copy and enter promo code {$coupon} in the cart / promo box before paying."
            : "Review product variant, seller rating, and any auto-applied cart discount on {$storeName}.",
        $isUs
            ? 'Complete checkout with Prime shipping, free store pickup, or cashback card rewards.'
            : 'Check eligible SBI/HDFC/ICICI/Axis bank card or UPI offers at checkout for maximum savings.',
    ];

    $comboUrl = ($storeSlug !== '' && $catSlug !== '') ? geo_region_url('deals/' . $storeSlug . '-' . $catSlug, $country) : '';
    $comboLabel = ($storeSlug !== '' && $catSlug !== '') ? "{$storeName} {$catName} Deals" : '';

    $bracketUrl = '';
    $bracketLabel = '';
    if ($price !== null && $price > 0) {
        $thresholds = $isUs ? [10, 25, 50, 100, 500] : [499, 999, 1999, 4999, 15000, 50000];
        foreach ($thresholds as $th) {
            if ($price <= $th) {
                $bracketUrl = geo_region_url('deals/under-' . $th, $country);
                $bracketLabel = $isUs ? ('US Deals Under $' . number_format($th)) : ('Deals Under ₹' . number_format($th));
                break;
            }
        }
    }

    return [
        'highlights'    => $highlights,
        'steps'         => $steps,
        'combo_url'     => $comboUrl,
        'combo_label'   => $comboLabel,
        'bracket_url'   => $bracketUrl,
        'bracket_label' => $bracketLabel,
    ];
}

/**
 * Return concise editorial shopping tips for Store landing pages (reduces thin content on empty/small stores).
 *
 * @return string[]
 */
function seo_store_rich_guide_lines(array $store, string $country = 'IN'): array
{
    $storeName = trim((string) ($store['name'] ?? 'Store'));
    $domain = trim((string) ($store['domain'] ?? ''));

    if (geo_normalize_country($country) === 'US') {
        return [
            "Compare verified {$storeName} US promo codes alongside cart Rollbacks and clearance markdowns.",
            "Before checking out on {$domain}, look for email welcome codes, student/military savings, and free shipping minimums.",
            "Use the Hot vs New toggle or upvote/report tools above so active {$storeName} deals surface first.",
        ];
    }

    return [
        "Compare verified {$storeName} India coupons alongside direct price drops and lightning offers.",
        "Always check SBI, HDFC, ICICI, Axis Bank credit/debit card discounts and UPI wallet rewards at {$domain} checkout.",
        "Check community Working / Not Working votes on each deal before ordering during flash sales.",
    ];
}

/**
 * Build valid hreflang pairs for /deals/ or /sale/ programmatic hubs only if the slug exists in both regions.
 *
 * @return array<string, string>
 */
function seo_hub_hreflang_pairs(PDO $pdo, string $slug, bool $isSaleHub = false): array
{
    $inHub = seo_resolve_programmatic_hub($pdo, $slug, $isSaleHub, 'IN');
    $usHub = seo_resolve_programmatic_hub($pdo, $slug, $isSaleHub, 'US');
    if ($inHub === null || $usHub === null) {
        return [];
    }
    $prefix = ($isSaleHub ? 'sale/' : 'deals/') . rawurlencode($slug);
    return seo_hreflang_pairs($prefix);
}

/**
 * Return or create persistent 32-char IndexNow verification key stored in `settings`.
 */
function seo_indexnow_key(PDO $pdo): string
{
    $curr = trim((string) setting('indexnow_api_key', ''));
    if (preg_match('/^[a-f0-9]{32}$/', $curr) === 1) {
        return $curr;
    }

    $generated = bin2hex(random_bytes(16));
    try {
        $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        $stmt->execute(['indexnow_api_key', $generated]);
        setting_reset_cache();
        return $generated;
    } catch (Throwable $e) {
        return hash('md5', APP_SECRET . '|' . PRODUCTION_DOMAIN);
    }
}

/**
 * Ping IndexNow API cleanly (production domain only; silent 2s max timeout) for live approved deal URLs.
 *
 * @param string[] $urls
 */
function seo_indexnow_ping_urls(PDO $pdo, array $urls): void
{
    if (parse_url(BASE_URL, PHP_URL_HOST) !== PRODUCTION_DOMAIN) {
        return;
    }
    if (!function_exists('curl_init')) {
        return;
    }

    $cleanUrls = [];
    foreach ($urls as $u) {
        $u = trim((string) $u);
        if ($u === '' || parse_url($u, PHP_URL_HOST) !== PRODUCTION_DOMAIN) {
            continue;
        }
        $cleanUrls[$u] = true;
        if (count($cleanUrls) >= 100) {
            break;
        }
    }
    if (empty($cleanUrls)) {
        return;
    }

    $key = seo_indexnow_key($pdo);
    $payload = json_encode([
        'host'        => PRODUCTION_DOMAIN,
        'key'         => $key,
        'keyLocation' => PRODUCTION_URL . '/indexnow-' . $key . '.txt',
        'urlList'     => array_keys($cleanUrls),
    ], JSON_UNESCAPED_SLASHES);
    if (!is_string($payload) || $payload === '') {
        return;
    }

    $ch = curl_init('https://api.indexnow.org/indexnow');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 2,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_NOSIGNAL       => true,
    ]);
    @curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    try {
        $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        $stmt->execute(['indexnow_last_ping', date('Y-m-d H:i:s') . ' (HTTP ' . $httpCode . ', ' . count($cleanUrls) . ' URLs)']);
        setting_reset_cache();
    } catch (Throwable $e) {
        // Non-fatal
    }
}

/**
 * Convenience wrapper to resolve deal IDs into canonical URLs and ping IndexNow if approved.
 *
 * @param int[] $dealIds
 */
function seo_indexnow_ping_deals(PDO $pdo, array $dealIds): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $dealIds), static fn (int $id): bool => $id > 0)));
    if (empty($ids)) {
        return;
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT slug, country FROM deals WHERE id IN ({$ph}) AND status = 'approved'");
    $stmt->execute($ids);
    $urls = [];
    foreach ($stmt->fetchAll() as $row) {
        $urls[] = deal_url((string) $row['slug'], (string) ($row['country'] ?? 'IN'));
    }
    if (!empty($urls)) {
        seo_indexnow_ping_urls($pdo, $urls);
    }
}

/**
 * Detect whether the HTTP client prefers Markdown (`Accept: text/markdown` or `?format=markdown`).
 */
function seo_wants_markdown(): bool
{
    if (PHP_SAPI === 'cli' || strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
        return false;
    }
    if (strtolower(trim((string) ($_GET['format'] ?? ''))) === 'markdown') {
        return true;
    }

    $accept = strtolower(trim((string) ($_SERVER['HTTP_ACCEPT'] ?? '')));
    if ($accept === '' || !str_contains($accept, 'text/markdown')) {
        return false;
    }

    $mdQ = null;
    $htmlQ = null;
    foreach (explode(',', $accept) as $part) {
        $segs = array_map('trim', explode(';', trim($part)));
        $mime = $segs[0] ?? '';
        $q = 1.0;
        foreach (array_slice($segs, 1) as $param) {
            if (str_starts_with($param, 'q=')) {
                $q = max(0.0, min(1.0, (float) substr($param, 2)));
            }
        }
        if ($mime === 'text/markdown') {
            $mdQ = $q;
        } elseif ($mime === 'text/html') {
            $htmlQ = $q;
        }
    }

    if ($mdQ === null || $mdQ <= 0.0) {
        return false;
    }

    return $htmlQ === null || $mdQ >= $htmlQ;
}

/**
 * Emit RFC 8288 Link discovery headers + Vary: Accept before response body starts.
 */
function seo_emit_agent_headers(?string $markdownAltUrl = null, bool $isPrivatePage = false): void
{
    static $emitted = false;
    if ($emitted || PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $emitted = true;

    header('Vary: Accept', false);
    if ($isPrivatePage) {
        return;
    }

    $altTarget = ($markdownAltUrl !== null && $markdownAltUrl !== '') ? $markdownAltUrl : seo_clean_canonical(null);
    $links = [
        '<' . url('llms.txt') . '>; rel="describedby"; type="text/plain"',
        '<' . url('sitemap.xml') . '>; rel="sitemap"; type="application/xml"',
        '<' . url('.well-known/mcp/server-card.json') . '>; rel="service-desc"; type="application/json"',
        '<' . geo_region_url('feed.xml', geo_active_country()) . '>; rel="alternate"; type="application/rss+xml"',
    ];
    if ($altTarget !== '') {
        $links[] = '<' . $altTarget . '>; rel="alternate"; type="text/markdown"';
    }
    header('Link: ' . implode(', ', $links));
}

/**
 * Output token-efficient UTF-8 Markdown with Link + Vary headers and exit cleanly.
 */
function seo_send_markdown_response(string $markdown, string $altUrl): void
{
    seo_emit_agent_headers($altUrl, false);
    if (!headers_sent()) {
        header('Content-Type: text/markdown; charset=utf-8');
        header('X-Robots-Tag: index, follow', true);
    }
    echo $markdown;
    exit;
}

/**
 * Format a compact Markdown list of deals (shared across homepage, store, category, and hub responses).
 *
 * @param array<int, array<string, mixed>> $deals
 */
function seo_markdown_deals_section(array $deals): string
{
    if (empty($deals)) {
        return "_No active deals available in this view._\n";
    }

    $lines = [];
    foreach (array_slice($deals, 0, 20) as $d) {
        $country = geo_normalize_country($d['country'] ?? 'IN');
        $currency = strtoupper(trim((string) ($d['currency'] ?? geo_currency_for_country($country))));
        $dealHref = deal_url((string) ($d['slug'] ?? ''), $country);
        $title = trim((string) ($d['title'] ?? 'Deal'));
        $store = trim((string) ($d['store_name'] ?? ''));
        $coupon = trim((string) ($d['coupon_code'] ?? ''));
        $hasPrice = ($d['price'] !== null && $d['price'] !== '' && is_numeric($d['price']));
        $priceTxt = '';
        if ($hasPrice) {
            $priceTxt = ((float) $d['price'] <= 0) ? 'FREE' : format_deal_price($d['price'], $currency, false);
        }
        $metaParts = array_filter([
            $priceTxt !== '' ? "Price: {$priceTxt}" : '',
            $store !== '' ? "Store: {$store}" : '',
            $coupon !== '' ? "Coupon: `{$coupon}`" : '',
            !empty($d['heat']) ? "Heat: {$d['heat']}" : '',
        ]);
        $lines[] = "- [{$title}]({$dealHref})" . (!empty($metaParts) ? (' — ' . implode(' | ', $metaParts)) : '');
    }

    return implode("\n", $lines) . "\n";
}

/**
 * Render clean homepage Markdown representation for AI agents requesting `Accept: text/markdown`.
 *
 * @param array<int, array<string, mixed>> $deals
 * @param array<int, array<string, mixed>> $categories
 * @param array<int, array<string, mixed>> $stores
 */
function seo_render_homepage_markdown(string $siteName, string $country, string $description, string $canonicalUrl, array $deals, array $categories, array $stores): void
{
    $isUs = geo_normalize_country($country) === 'US';
    $regionLabel = $isUs ? 'United States (USD)' : 'India (INR)';
    $contact = seo_business_contact_info();

    $md = [];
    $md[] = "# {$siteName} — {$regionLabel} Online Deals & Coupons";
    $md[] = '';
    $md[] = "> {$description}";
    $md[] = '';
    $md[] = "## Quick Navigation";
    $md[] = "- [India Deals (INR)](" . url('') . ")";
    $md[] = "- [US Deals (USD)](" . url('us/') . ")";
    $md[] = "- [All Stores](" . geo_region_url('store', $country) . ")";
    $md[] = "- [All Categories](" . geo_region_url('category', $country) . ")";
    $md[] = "- [RSS Feed](" . geo_region_url('feed.xml', $country) . ")";
    $md[] = "- [llms.txt](" . url('llms.txt') . ")";
    $md[] = "- [MCP Server Card](" . url('.well-known/mcp/server-card.json') . ")";
    $md[] = '';
    $md[] = "## Top Active Deals";
    $md[] = seo_markdown_deals_section($deals);
    if (!empty($categories)) {
        $md[] = "## Categories";
        $catLinks = [];
        foreach (array_slice($categories, 0, 17) as $c) {
            $catLinks[] = '[' . (string) $c['name'] . '](' . category_url((string) $c['slug'], $country) . ')';
        }
        $md[] = implode(' | ', $catLinks);
        $md[] = '';
    }
    if (!empty($stores)) {
        $md[] = "## Top Stores";
        $stLinks = [];
        foreach (array_slice($stores, 0, 15) as $st) {
            $stLinks[] = '[' . (string) $st['name'] . '](' . store_url((string) $st['slug'], $country) . ')';
        }
        $md[] = implode(' | ', $stLinks);
        $md[] = '';
    }
    $md[] = "## Contact & Policies";
    if ($contact['email'] !== '') {
        $md[] = "- Email: [{$contact['email']}](mailto:{$contact['email']})";
    }
    if ($contact['phone'] !== '' && $contact['phone_href'] !== '') {
        $md[] = "- Phone: [{$contact['phone']}](tel:{$contact['phone_href']})";
    }
    if ($contact['address_text'] !== '') {
        $md[] = "- Address: {$contact['address_text']}";
    }
    $md[] = "- [Contact Form](" . url('contact.php') . ") | [About](" . url('about.php') . ") | [Privacy Policy](" . url('privacy.php') . ") | [Affiliate Disclosure](" . url('affiliate-disclosure.php') . ")";

    seo_send_markdown_response(implode("\n", $md) . "\n", $canonicalUrl);
}

/**
 * Render clean single-deal Markdown representation for `Accept: text/markdown`.
 *
 * @param array{highlights: array<int, array{label: string, value: string}>, steps: string[]} $highlightsData
 */
function seo_render_deal_markdown(array $deal, string $siteName, string $canonicalUrl, string $summaryText, bool $expired, array $highlightsData): void
{
    $country = geo_normalize_country($deal['country'] ?? 'IN');
    $currency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($country))));
    $hasPrice = ($deal['price'] !== null && $deal['price'] !== '' && is_numeric($deal['price']));
    $priceStr = $hasPrice ? (((float) $deal['price'] <= 0) ? 'FREE' : format_deal_price($deal['price'], $currency, false)) : 'See Offer';
    $mrpStr = ($deal['mrp'] !== null && $deal['mrp'] !== '' && is_numeric($deal['mrp'])) ? format_deal_price($deal['mrp'], $currency, false) : '';

    $md = [];
    $md[] = '# ' . trim((string) $deal['title']);
    $md[] = '';
    $md[] = '- **Status:** ' . ($expired ? 'Expired' : 'Active');
    $md[] = '- **Price:** ' . $priceStr . ($mrpStr !== '' ? " (Regular: {$mrpStr})" : '');
    if (!empty($deal['store_name'])) {
        $md[] = '- **Store:** ' . (string) $deal['store_name'];
    }
    if (!empty($deal['category_name'])) {
        $md[] = '- **Category:** ' . (string) $deal['category_name'];
    }
    if (!empty($deal['coupon_code'])) {
        $md[] = '- **Coupon Code:** `' . trim((string) $deal['coupon_code']) . '`';
    }
    $md[] = '- **Canonical URL:** ' . $canonicalUrl;
    $md[] = '';
    $md[] = '## Summary';
    $md[] = $summaryText;
    if (!empty($deal['description'])) {
        $md[] = '';
        $md[] = '## Offer Details';
        $md[] = trim((string) $deal['description']);
    }
    if (!empty($highlightsData['steps'])) {
        $md[] = '';
        $md[] = '## How to Grab';
        foreach ($highlightsData['steps'] as $i => $s) {
            $md[] = ($i + 1) . '. ' . $s;
        }
    }

    seo_send_markdown_response(implode("\n", $md) . "\n", $canonicalUrl);
}

/**
 * Render clean Store / Category / Hub collection Markdown response for `Accept: text/markdown`.
 *
 * @param array<int, array<string, mixed>> $deals
 * @param array<int, array{q: string, a: string}> $faqs
 */
function seo_render_collection_markdown(string $heading, string $description, string $canonicalUrl, array $deals, array $faqs = []): void
{
    $md = [
        "# {$heading}",
        '',
        "> {$description}",
        '',
        '- **Canonical URL:** ' . $canonicalUrl,
        '',
        '## Live Offers',
        seo_markdown_deals_section($deals),
    ];
    if (!empty($faqs)) {
        $md[] = '## Frequently Asked Questions';
        foreach ($faqs as $faq) {
            $md[] = '### ' . (string) $faq['q'];
            $md[] = (string) $faq['a'];
            $md[] = '';
        }
    }

    seo_send_markdown_response(implode("\n", $md) . "\n", $canonicalUrl);
}
