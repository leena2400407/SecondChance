<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/listing-functions.php';

$studentCount = 0;
$rehomedCount = 0;
$savedTotal = 0.0;
$dbCategories = [];
$dbProducts = [];

try {
    $userRow = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'user'")->fetch_assoc();
    $studentCount = (int) ($userRow['total'] ?? 0);

    $productRow = $conn->query(
        "SELECT COUNT(*) AS sold_count, COALESCE(SUM(price), 0) AS sold_total
         FROM products
         WHERE status = 'sold' AND admin_hidden = 0"
    )->fetch_assoc();
    $rehomedCount = (int) ($productRow['sold_count'] ?? 0);
    $savedTotal = (float) ($productRow['sold_total'] ?? 0);

    $catResult = $conn->query('SELECT id, name FROM categories ORDER BY name ASC');
    if ($catResult) {
        $dbCategories = $catResult->fetch_all(MYSQLI_ASSOC);
    }

    $prodResult = $conn->query(
        "SELECT p.id, p.category_id, p.title, p.description, p.price,
                p.item_condition, p.image, p.instapay_account, p.accepts_cash,
                COALESCE(c.name, 'Uncategorized') AS category_name,
                u.fname, u.lname
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN users u ON u.id = p.seller_id
         WHERE p.status = 'available' AND p.admin_hidden = 0
         ORDER BY p.id DESC"
    );
    if ($prodResult) {
        $dbProducts = $prodResult->fetch_all(MYSQLI_ASSOC);
    }
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
}

function categoryIconSvg(string $name): string
{
    $lower = mb_strtolower($name, 'UTF-8');

    if (str_contains($lower, 'art') || str_contains($lower, 'arch')) {
        return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>';
    }

    if (str_contains($lower, 'book') || str_contains($lower, 'note')) {
        return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>';
    }

    if (str_contains($lower, 'elect') || str_contains($lower, 'calc')) {
        return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2"></rect><line x1="8" y1="6" x2="16" y2="6"></line><line x1="8" y1="10" x2="10" y2="10"></line><line x1="14" y1="10" x2="16" y2="10"></line><line x1="8" y1="14" x2="10" y2="14"></line><line x1="14" y1="14" x2="16" y2="14"></line><line x1="8" y1="18" x2="16" y2="18"></line></svg>';
    }

    if (str_contains($lower, 'lab')) {
        return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2v7.31L4.14 19.53A2 2 0 0 0 5.86 22h12.28a2 2 0 0 0 1.72-2.47L14 9.31V2"></path><line x1="8" y1="2" x2="16" y2="2"></line><line x1="9" y1="15" x2="15" y2="15"></line></svg>';
    }

    return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>';
}

$conditionMeta = [
    'like_new' => ['label' => 'Like New', 'class' => 'badge-condition-like-new'],
    'good' => ['label' => 'Good', 'class' => 'badge-condition-good'],
    'fair' => ['label' => 'Fair', 'class' => 'badge-condition-fair'],
];

$reviews = [
    [
        'id' => '',
        'name' => 'Mariam Khaled',
        'quote' => 'I listed my Casio fx-991EX calculator after finishing my Math 3 midterm. The AI suggested 450 EGP, a sophomore messaged me that same evening, and we met at the engineering library. Super smooth!',
        'can_edit' => false,
    ],
];

$reviewsFile = __DIR__ . '/data/reviews.json';
$reviewErrors = [];
$reviewFlash = $_SESSION['review_flash'] ?? '';
unset($_SESSION['review_flash']);

$reviewName = isLoggedIn() ? ($_SESSION['full_name'] ?? $_SESSION['fname'] ?? '') : '';
$reviewQuote = '';
$editReviewId = '';
$showReviewForm = false;

function reviewFallbackId(array $item): string
{
    $existingId = $item['id'] ?? '';
    if (is_string($existingId) && $existingId !== '') {
        return $existingId;
    }

    return substr(
        sha1(($item['name'] ?? '') . '|' . ($item['created_at'] ?? '') . '|' . ($item['quote'] ?? '')),
        0,
        16
    );
}

function canEditStoredReview(array $item, string $reviewId): bool
{
    if (isAdmin()) {
        return true;
    }

    $currentUserId = isLoggedIn() ? (int) ($_SESSION['user_id'] ?? 0) : 0;
    $ownerId = isset($item['user_id']) ? (int) $item['user_id'] : 0;

    if ($ownerId > 0) {
        return $currentUserId > 0 && $ownerId === $currentUserId;
    }

    $sessionIds = $_SESSION['my_review_ids'] ?? [];
    if (is_array($sessionIds) && in_array($reviewId, $sessionIds, true)) {
        return true;
    }

    // Allow editing legacy entries saved before IDs/ownership were attached.
    return empty($item['id']);
}

function loadStoredReviews(string $filePath): array
{
    if (!is_file($filePath)) {
        return [];
    }

    $raw = @file_get_contents($filePath);
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $valid = [];
    foreach ($decoded as $item) {
        if (
            is_array($item)
            && is_string($item['name'] ?? null)
            && is_string($item['quote'] ?? null)
        ) {
            $id = reviewFallbackId($item);
            $valid[] = [
                'id' => $id,
                'name' => $item['name'],
                'quote' => $item['quote'],
                'can_edit' => canEditStoredReview($item, $id),
            ];
        }
    }

    return $valid;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array(formText('action'), ['add_review', 'edit_review'], true)) {
    $reviewAction = formText('action');
    $showReviewForm = true;
    $reviewName = formText('reviewer_name');
    $reviewQuote = formText('review_quote');
    $editReviewId = $reviewAction === 'edit_review' ? formText('review_id') : '';

    if (!validToken()) {
        $reviewErrors[] = 'Please refresh the page and try again.';
    }

    if ($reviewAction === 'edit_review' && $editReviewId === '') {
        $reviewErrors[] = 'Invalid review selected for editing.';
    }

    if (mb_strlen($reviewName) < 2 || mb_strlen($reviewName) > 60) {
        $reviewErrors[] = 'Name must contain 2 to 60 characters.';
    }

    if (mb_strlen($reviewQuote) < 10 || mb_strlen($reviewQuote) > 500) {
        $reviewErrors[] = 'Review must contain 10 to 500 characters.';
    }

    if (!$reviewErrors) {
        $dir = dirname($reviewsFile);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $reviewErrors[] = 'Could not prepare the reviews storage folder.';
        } else {
            $fp = @fopen($reviewsFile, 'c+');
            if (!$fp || !flock($fp, LOCK_EX)) {
                if ($fp) {
                    fclose($fp);
                }
                $reviewErrors[] = 'Could not save your review. Please try again.';
            } else {
                $existingRaw = stream_get_contents($fp);
                $decoded = ($existingRaw !== false && trim($existingRaw) !== '')
                    ? json_decode($existingRaw, true)
                    : [];
                $stored = is_array($decoded) ? $decoded : [];

                if ($reviewAction === 'add_review') {
                    $newReviewId = bin2hex(random_bytes(8));
                    array_unshift($stored, [
                        'id' => $newReviewId,
                        'user_id' => isLoggedIn() ? (int) $_SESSION['user_id'] : null,
                        'name' => $reviewName,
                        'quote' => $reviewQuote,
                        'created_at' => date('c'),
                    ]);

                    if (!isset($_SESSION['my_review_ids']) || !is_array($_SESSION['my_review_ids'])) {
                        $_SESSION['my_review_ids'] = [];
                    }
                    $_SESSION['my_review_ids'][] = $newReviewId;
                } else {
                    $foundAndUpdated = false;
                    foreach ($stored as $idx => $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $itemId = reviewFallbackId($item);
                        if ($itemId === $editReviewId) {
                            if (!canEditStoredReview($item, $itemId)) {
                                $reviewErrors[] = 'You can only edit your own review.';
                                break;
                            }
                            $stored[$idx]['id'] = $itemId;
                            if (!isset($stored[$idx]['user_id']) && isLoggedIn()) {
                                $stored[$idx]['user_id'] = (int) $_SESSION['user_id'];
                            }
                            $stored[$idx]['name'] = $reviewName;
                            $stored[$idx]['quote'] = $reviewQuote;
                            $stored[$idx]['updated_at'] = date('c');

                            if (!isset($_SESSION['my_review_ids']) || !is_array($_SESSION['my_review_ids'])) {
                                $_SESSION['my_review_ids'] = [];
                            }
                            if (!in_array($itemId, $_SESSION['my_review_ids'], true)) {
                                $_SESSION['my_review_ids'][] = $itemId;
                            }
                            $foundAndUpdated = true;
                            break;
                        }
                    }

                    if (!$reviewErrors && !$foundAndUpdated) {
                        $reviewErrors[] = 'The selected review could not be found.';
                    }
                }

                if (!$reviewErrors) {
                    $encoded = json_encode($stored, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                    if ($encoded === false) {
                        $reviewErrors[] = 'Could not encode your review.';
                    } else {
                        ftruncate($fp, 0);
                        rewind($fp);
                        fwrite($fp, $encoded . PHP_EOL);
                        fflush($fp);
                    }
                }

                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }

        if (!$reviewErrors) {
            $_SESSION['review_flash'] = $reviewAction === 'edit_review'
                ? 'Your review has been updated.'
                : 'Thank you! Your review has been added.';
            header('Location: index.php#testimonialsSection');
            exit;
        }
    }
}

$reviews = array_merge($reviews, loadStoredReviews($reviewsFile));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Second Chance | University Pre-Loved & Course Gear Marketplace</title>
  <meta name="description" content="Second Chance is the dedicated university marketplace for students to buy, sell, or exchange used textbooks, calculators, Arduino kits, medical coats, and campus essentials safely inside their university.">
  
  <!-- Main Stylesheet -->
  <link rel="stylesheet" href="assets/index.css">
</head>
<body>

  <!-- Navigation Bar Component -->
  <?php include 'includes/navbar.php'; ?>

  <!-- =========================================================================
       Hero Section
       ========================================================================= -->
  <section class="hero-section">
    <div class="container">
      <div class="hero-grid">
        <!-- Hero Left Column -->
        <div class="hero-left">
          <h1 class="hero-title">
            Pass It Forward.<br>
            <em>Save Big</em> on Campus Essentials.
          </h1>

          <p class="hero-subtitle">
            The curated student marketplace to buy, sell, or exchange textbooks, Casio calculators, Arduino &amp; electronics kits, and lab gear with verified students in your university.
          </p>

          <!-- Hero CTA Button -->
          <div>
            <a href="#showcaseSection" class="btn btn-primary" id="heroSearchBtn">
              Search Campus
            </a>
          </div>

          <!-- Hero Trust & Impact Counters -->
          <div class="hero-stats-row">
            <div class="stat-item">
              <span class="stat-num"><?= escape(number_format($studentCount)) ?></span>
              <span class="stat-label">Registered Students</span>
            </div>
            <div class="stat-item">
              <span class="stat-num"><?= escape(number_format($rehomedCount)) ?></span>
              <span class="stat-label">Items Rehomed</span>
            </div>
            <div class="stat-item">
              <span class="stat-num"><?= escape(number_format($savedTotal, 0)) ?></span>
              <span class="stat-label">EGP Saved in Tuition Gear</span>
            </div>
          </div>
        </div>

        <!-- Hero Right Column (Dynamic Campus Product Slideshow) -->
        <div class="hero-right">
          <div class="hero-slideshow-container" id="heroSlideshow">
            <!-- Top Controls & Counter -->
            <div class="slideshow-top-meta">
              <span class="slideshow-counter" id="slideCounter">
                <span style="color:var(--color-primary); font-weight:800;">1 / 6</span> • Campus Product Showcase
              </span>
              <div class="slideshow-nav-buttons">
                <button class="slideshow-arrow-btn" id="slidePrevBtn" type="button" aria-label="Previous Slide">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"></polyline></svg>
                </button>
                <button class="slideshow-arrow-btn" id="slideNextBtn" type="button" aria-label="Next Slide">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                </button>
              </div>
            </div>

            <!-- Slides Track -->
            <div class="slideshow-track">
              <!-- Slide 1: Arduino Uno Kit -->
              <div class="hero-slide active" data-index="0">
                <div class="hero-card-header">
                  <span class="hero-card-condition">Like New</span>
                </div>
                <div class="hero-card-visual">
                  <img src="https://images.unsplash.com/photo-1553406830-ef2513450d76?auto=format&fit=crop&w=700&q=80" alt="Arduino Uno Complete Kit">
                  <div class="hero-card-ai-badge">
                    AI Valued: 490 – 550 EGP
                  </div>
                </div>
                <div class="hero-card-body">
                  <h3>Arduino Uno Rev3 Starter Kit</h3>
                  <p>Complete with breadboard, ultrasonic sensor, RFID, 16x2 LCD &amp; organizer box. Passed Digital Systems course!</p>
                </div>
                <div class="hero-card-footer">
                  <div class="hero-card-price-group">
                    <span class="hero-card-price">520 EGP</span>
                    <span class="hero-card-old-price">Retail: 850 EGP (Save 39%)</span>
                  </div>
                  <button class="btn btn-primary btn-sm" onclick="openQuickView(1)">Quick View</button>
                </div>
              </div>

              <!-- Slide 2: Casio fx-991EX Calculator -->
              <div class="hero-slide" data-index="1">
                <div class="hero-card-header">
                  <span class="hero-card-condition">Like New</span>
                </div>
                <div class="hero-card-visual">
                  <img src="https://images.unsplash.com/photo-1594980596870-8aa52a78d8cd?auto=format&fit=crop&w=700&q=80" alt="Casio Calculator">
                  <div class="hero-card-ai-badge">
                    AI Valued: 450 – 500 EGP
                  </div>
                </div>
                <div class="hero-card-body">
                  <h3>Casio fx-991EX ClassWiz Calculator</h3>
                  <p>High-resolution screen, QR code matrix calculation, hard slide case included. Zero scratches on screen!</p>
                </div>
                <div class="hero-card-footer">
                  <div class="hero-card-price-group">
                    <span class="hero-card-price">480 EGP</span>
                    <span class="hero-card-old-price">Retail: 750 EGP (Save 36%)</span>
                  </div>
                  <button class="btn btn-primary btn-sm" onclick="openQuickView(2)">Quick View</button>
                </div>
              </div>

              <!-- Slide 3: Pure Cotton Lab Coat & Dissection Kit -->
              <div class="hero-slide" data-index="2">
                <div class="hero-card-header">
                  <span class="hero-card-condition">Like New</span>
                </div>
                <div class="hero-card-visual">
                  <img src="https://images.unsplash.com/photo-1582719471384-894fbb16e074?auto=format&fit=crop&w=700&q=80" alt="Medical Lab Coat">
                  <div class="hero-card-ai-badge">
                    AI Valued: 320 – 360 EGP
                  </div>
                </div>
                <div class="hero-card-body">
                  <h3>Cotton Lab Coat + Dissection Kit</h3>
                  <p>Pure cotton white lab coat (Size L) freshly dry-cleaned, with a 7-piece stainless surgical dissection pouch.</p>
                </div>
                <div class="hero-card-footer">
                  <div class="hero-card-price-group">
                    <span class="hero-card-price">340 EGP</span>
                    <span class="hero-card-old-price">Retail: 580 EGP (Save 41%)</span>
                  </div>
                  <button class="btn btn-primary btn-sm" onclick="openQuickView(4)">Quick View</button>
                </div>
              </div>

              <!-- Slide 4: Rotring Drawing Set -->
              <div class="hero-slide" data-index="3">
                <div class="hero-card-header">
                  <span class="hero-card-condition" style="background:#e3f2fd; color:#1565c0;">Good Condition</span>
                </div>
                <div class="hero-card-visual">
                  <img src="https://images.unsplash.com/photo-1513542789411-b6a5d4f31634?auto=format&fit=crop&w=700&q=80" alt="Architecture Drafting Set">
                  <div class="hero-card-ai-badge">
                    AI Valued: 460 – 520 EGP
                  </div>
                </div>
                <div class="hero-card-body">
                  <h3>Rotring Technical Pens &amp; 90cm T-Square</h3>
                  <p>3 Isograph technical pens (0.2, 0.35, 0.5mm), compass with extension bar, set squares, and acrylic T-square.</p>
                </div>
                <div class="hero-card-footer">
                  <div class="hero-card-price-group">
                    <span class="hero-card-price">490 EGP</span>
                    <span class="hero-card-old-price">Retail: 950 EGP (Save 48%)</span>
                  </div>
                  <button class="btn btn-primary btn-sm" onclick="openQuickView(5)">Quick View</button>
                </div>
              </div>

              <!-- Slide 5: Raspberry Pi 4 Model B -->
              <div class="hero-slide" data-index="4">
                <div class="hero-card-header">
                  <span class="hero-card-condition">Like New</span>
                </div>
                <div class="hero-card-visual">
                  <img src="https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=700&q=80" alt="Raspberry Pi 4">
                  <div class="hero-card-ai-badge">
                    AI Valued: 1750 – 1950 EGP
                  </div>
                </div>
                <div class="hero-card-body">
                  <h3>Raspberry Pi 4 (4GB RAM) + Cooler Case</h3>
                  <p>Includes passive aluminum heatsink case with dual quiet fans, 5V 3A Type-C power adapter, and 32GB MicroSD.</p>
                </div>
                <div class="hero-card-footer">
                  <div class="hero-card-price-group">
                    <span class="hero-card-price">1850 EGP</span>
                    <span class="hero-card-old-price">Retail: 2600 EGP (Save 29%)</span>
                  </div>
                  <button class="btn btn-primary btn-sm" onclick="openQuickView(3)">Quick View</button>
                </div>
              </div>

              <!-- Slide 6: Organic Chemistry Molecular Kit -->
              <div class="hero-slide" data-index="5">
                <div class="hero-card-header">
                  <span class="hero-card-condition">Like New</span>
                </div>
                <div class="hero-card-visual">
                  <img src="https://images.unsplash.com/photo-1532187863486-abf9dbad1b69?auto=format&fit=crop&w=700&q=80" alt="Chemistry Molecular Kit">
                  <div class="hero-card-ai-badge">
                    AI Valued: 290 – 330 EGP
                  </div>
                </div>
                <div class="hero-card-body">
                  <h3>Organic Chemistry Molecular Model Kit</h3>
                  <p>240 pieces with all atom bonds, removal tool, and protective case for organic chemistry and stereochemistry.</p>
                </div>
                <div class="hero-card-footer">
                  <div class="hero-card-price-group">
                    <span class="hero-card-price">310 EGP</span>
                    <span class="hero-card-old-price">Retail: 550 EGP (Save 44%)</span>
                  </div>
                  <button class="btn btn-primary btn-sm" onclick="openQuickView(7)">Quick View</button>
                </div>
              </div>
            </div>

            <!-- Dots Pagination -->
            <div class="slideshow-dots" id="slideshowDots">
              <button class="slide-dot active" data-slide="0" aria-label="Slide 1"></button>
              <button class="slide-dot" data-slide="1" aria-label="Slide 2"></button>
              <button class="slide-dot" data-slide="2" aria-label="Slide 3"></button>
              <button class="slide-dot" data-slide="3" aria-label="Slide 4"></button>
              <button class="slide-dot" data-slide="4" aria-label="Slide 5"></button>
              <button class="slide-dot" data-slide="5" aria-label="Slide 6"></button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       Product Categories Section
       ========================================================================= -->
  <section class="categories-section" id="categoriesSection">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Campus Catalog</span>
        <h2 class="section-title">Explore by <span>Category</span></h2>
        <p class="section-desc">
          Find textbooks, calculators, lab gear, art supplies, and everyday campus accessories listed by fellow students.
        </p>
      </div>

      <div class="categories-grid" style="grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));">
        <?php foreach ($dbCategories as $cat): ?>
          <div class="category-card" data-category="<?= (int) $cat['id'] ?>">
            <div class="category-icon-wrapper">
              <?= categoryIconSvg($cat['name']) ?>
            </div>
            <h3 class="category-title"><?= escape($cat['name']) ?></h3>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       Product Showcase Section (Live Listings by Category)
       ========================================================================= -->
  <section class="showcase-section" id="showcaseSection">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Campus Catalog</span>
        <h2 class="section-title">Discover <span>Pre-Loved Gear</span> by Category</h2>
        <p class="section-desc">
          Browse items listed by students across categories, compare against AI suggested price ranges, and arrange a safe campus meetup.
        </p>
      </div>

      <!-- Filter Pills Toolbar by Category -->
      <div class="showcase-toolbar">
        <div class="filter-pills">
          <button class="filter-pill active" data-category="all">All Categories</button>
          <?php foreach ($dbCategories as $cat): ?>
            <button class="filter-pill" data-category="<?= (int) $cat['id'] ?>"><?= escape($cat['name']) ?></button>
          <?php endforeach; ?>
        </div>

        <div class="sort-select-wrapper">
          <select id="sortSelect">
            <option value="featured">Sort by: Newest First</option>
            <option value="low-high">Price: Low to High</option>
            <option value="high-low">Price: High to Low</option>
          </select>
        </div>
      </div>

      <!-- Live Database Products Grid -->
      <div class="products-grid" id="liveProductsGrid">
        <?php foreach ($dbProducts as $item): ?>
          <?php
          $itemId = (int) $item['id'];
          $catId = (int) $item['category_id'];
          $cond = $conditionMeta[$item['item_condition']] ?? ['label' => 'Pre-Loved', 'class' => 'badge-condition-good'];
          $imagePath = listingImage($item['image'] ?? '');
          $sellerName = trim(($item['fname'] ?? '') . ' ' . ($item['lname'] ?? ''));
          $sellerInitial = $sellerName !== '' ? mb_strtoupper(mb_substr($sellerName, 0, 1, 'UTF-8'), 'UTF-8') : 'S';
          $paymentParts = [];
          if (!empty($item['accepts_cash'])) {
              $paymentParts[] = 'Cash';
          }
          if (!empty($item['instapay_account'])) {
              $paymentParts[] = 'InstaPay';
          }
          $paymentLabel = $paymentParts ? implode(' • ', $paymentParts) : 'Campus Meetup';
          ?>
          <a
            href="product-details.php?id=<?= $itemId ?>"
            class="product-card"
            data-id="<?= $itemId ?>"
            data-category-id="<?= $catId ?>"
            data-price="<?= (float) $item['price'] ?>"
            style="text-decoration:none; color:inherit;"
          >
            <div class="product-image-container">
              <?php if ($imagePath): ?>
                <img src="<?= escape($imagePath) ?>" alt="<?= escape($item['title']) ?>" loading="lazy">
              <?php else: ?>
                <span style="color:var(--color-lavender); font-size:0.85rem; font-weight:600;">No photo</span>
              <?php endif; ?>

              <div class="product-badges">
                <span class="badge <?= escape($cond['class']) ?>"><?= escape($cond['label']) ?></span>
              </div>
            </div>

            <div class="product-content">
              <div class="product-meta-row">
                <span class="product-category-tag"><?= escape($item['category_name']) ?></span>
              </div>

              <h3 class="product-title" title="<?= escape($item['title']) ?>"><?= escape($item['title']) ?></h3>

              <div class="product-pricing-row">
                <span class="current-price"><?= number_format((float) $item['price'], 2) ?> EGP</span>
              </div>
            </div>

            <div class="product-card-footer">
              <div class="seller-info">
                <div class="seller-avatar"><?= escape($sellerInitial) ?></div>
                <div>
                  <div class="seller-name"><?= escape($sellerName !== '' ? $sellerName : 'Student Seller') ?></div>
                </div>
              </div>
              <span style="font-size:0.75rem; color:var(--color-secondary); font-weight:600;"><?= escape($paymentLabel) ?></span>
            </div>
          </a>
        <?php endforeach; ?>

        <p id="liveProductsEmpty" <?= $dbProducts ? 'hidden' : '' ?> style="grid-column: 1 / -1; text-align: center; padding: 28px 16px; color: var(--color-secondary); font-size: 0.95rem;">
          No listings available in this category yet.
        </p>
      </div>

      <script>
      (function () {
        const grid = document.getElementById('liveProductsGrid');
        const emptyBox = document.getElementById('liveProductsEmpty');
        const sortSelect = document.getElementById('sortSelect');
        if (!grid) return;

        const cards = Array.from(grid.querySelectorAll('.product-card'));
        const catCards = document.querySelectorAll('.category-card');
        const pills = document.querySelectorAll('.filter-pill');
        let activeCategory = 'all';

        function applyCategoryAndSort() {
          const mode = sortSelect ? sortSelect.value : 'featured';
          const sorted = cards.slice().sort(function (a, b) {
            if (mode === 'low-high') {
              return Number(a.dataset.price) - Number(b.dataset.price);
            }
            if (mode === 'high-low') {
              return Number(b.dataset.price) - Number(a.dataset.price);
            }
            return Number(b.dataset.id) - Number(a.dataset.id);
          });

          let visibleCount = 0;
          sorted.forEach(function (card) {
            const matches = activeCategory === 'all' || card.dataset.categoryId === activeCategory;
            card.hidden = !matches;
            card.style.display = matches ? '' : 'none';
            if (matches) visibleCount++;
            grid.appendChild(card);
          });

          if (emptyBox) {
            grid.appendChild(emptyBox);
            emptyBox.hidden = visibleCount > 0;
            emptyBox.style.display = visibleCount > 0 ? 'none' : '';
          }
        }

        function selectCategory(cat) {
          activeCategory = String(cat || 'all');
          catCards.forEach(function (c) {
            c.classList.toggle('active', c.getAttribute('data-category') === activeCategory);
          });
          pills.forEach(function (p) {
            p.classList.toggle('active', p.getAttribute('data-category') === activeCategory);
          });
          applyCategoryAndSort();
        }

        catCards.forEach(function (card) {
          card.addEventListener('click', function () {
            selectCategory(card.getAttribute('data-category'));
          });
        });

        pills.forEach(function (pill) {
          pill.addEventListener('click', function () {
            selectCategory(pill.getAttribute('data-category'));
          });
        });

        if (sortSelect) {
          sortSelect.addEventListener('change', function () {
            applyCategoryAndSort();
            if (typeof window.showToast === 'function') {
              window.showToast('Sorted listings');
            }
          });
        }

        applyCategoryAndSort();
      })();
      </script>

      <div style="text-align:center; margin-top:48px;">
        <a href="index.php#showcaseSection" class="btn btn-secondary btn-lg">
          Browse All Listings
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 12h14M12 5l7 7-7 7"></path></svg>
        </a>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       AI Feature Section: Fair Price Suggestion (Standout Feature Demo)
       ========================================================================= -->
  <section class="ai-feature-section" id="aiPriceSection">
    <div class="container">
      <div class="ai-feature-grid">
        <!-- Left: AI Feature Explanation -->
        <div class="ai-feature-info">
          <div class="ai-pill">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
            Standout AI Innovation
          </div>

          <h2 class="ai-title">
            Fair Price Suggestion.<br>
            <em>No More Guesswork.</em>
          </h2>

          <p class="ai-desc">
            Never wonder whether you're overpaying or underpricing. When listing or browsing, our intelligent valuation algorithm analyzes completed sales from peer students across Egyptian universities to recommend a balanced fair price range.
          </p>

          <div class="ai-bullet-list">
            <div class="ai-bullet">
              <div class="ai-bullet-icon">✓</div>
              <div class="ai-bullet-text">
                <h4>Ground-Truth Student Transactions</h4>
                <p>Calculates weighted median prices based on recent sales from Cairo Univ, GUC, AUC, and Ain Shams.</p>
              </div>
            </div>

            <div class="ai-bullet">
              <div class="ai-bullet-icon">✓</div>
              <div class="ai-bullet-text">
                <h4>Condition &amp; Accessories Aware</h4>
                <p>Accounts for cosmetic condition, original packaging, jumper wires, manuals, and included sensors.</p>
              </div>
            </div>

            <div class="ai-bullet">
              <div class="ai-bullet-icon">✓</div>
              <div class="ai-bullet-text">
                <h4>100% Seller Freedom</h4>
                <p>The AI suggests a sweet spot for a fast 48-hour sale, but the student seller always chooses the final asking price.</p>
              </div>
            </div>
          </div>
        </div>

        <!-- Right: Interactive Live AI Calculator Widget -->
        <div class="ai-interactive-card">
          <div class="ai-card-top">
            <div class="ai-card-title">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
              Live Campus Price Estimator
            </div>
            <div class="ai-live-pulse">Campus Model Active</div>
          </div>

          <div class="ai-form-group">
            <label class="ai-form-label" for="aiItemSelect">Select Course Item / Hardware</label>
            <select id="aiItemSelect" class="ai-select">
              <option value="arduino_uno">Arduino Uno Rev3 Starter Kit + Breadboard &amp; Sensors</option>
              <option value="casio_991">Casio fx-991EX ClassWiz Scientific Calculator</option>
              <option value="ti84_calc">TI-84 Plus CE Graphing Calculator</option>
              <option value="stewart_calc">Stewart Calculus: Early Transcendentals (Metric Ed.)</option>
              <option value="medical_coat">Pure Cotton Medical Lab Coat + Dissection Set</option>
              <option value="architecture_set">Rotring Technical Pens + 90cm T-Square</option>
              <option value="raspberry_pi">Raspberry Pi 4 Model B (4GB RAM) with Case</option>
            </select>
          </div>

          <div class="ai-form-group">
            <label class="ai-form-label">Physical Condition</label>
            <div class="condition-radio-group">
              <div>
                <input type="radio" id="cond_new" name="ai_condition" value="new">
                <label for="cond_new" class="condition-pill-label">Brand New</label>
              </div>
              <div>
                <input type="radio" id="cond_likenew" name="ai_condition" value="like_new" checked>
                <label for="cond_likenew" class="condition-pill-label">Like New</label>
              </div>
              <div>
                <input type="radio" id="cond_good" name="ai_condition" value="good">
                <label for="cond_good" class="condition-pill-label">Good</label>
              </div>
              <div>
                <input type="radio" id="cond_fair" name="ai_condition" value="fair">
                <label for="cond_fair" class="condition-pill-label">Fair</label>
              </div>
            </div>
          </div>

          <!-- Product Photo Upload for Visual AI Inspection -->
          <div class="ai-form-group">
            <label class="ai-form-label">Product Photo (Visual AI Condition Scan)</label>
            <div class="ai-upload-dropzone" id="aiPhotoDropzone">
              <input type="file" id="aiPhotoInput" accept="image/*" style="display:none;">
              
              <div class="ai-upload-empty" id="aiUploadEmpty">
                <div class="ai-upload-icon">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                    <circle cx="8.5" cy="8.5" r="1.5"></circle>
                    <polyline points="21 15 16 10 5 21"></polyline>
                  </svg>
                </div>
                <div class="ai-upload-text">
                  <span>Click to insert item photo</span> or drag &amp; drop
                  <div style="font-size:0.72rem; color:var(--color-lavender); margin-top:2px;">PNG, JPG, WEBP • Visual analysis of wear &amp; accessories</div>
                </div>
              </div>

              <!-- Upload Preview State -->
              <div class="ai-upload-preview" id="aiUploadPreview" style="display:none;">
                <div class="ai-preview-img-wrap">
                  <img id="aiPreviewImg" src="" alt="Item Preview">
                </div>
                <div class="ai-preview-info">
                  <div class="ai-preview-name" id="aiPreviewName">product-photo.jpg</div>
                  <div class="ai-preview-tag">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    Visual AI Scan Ready
                  </div>
                  <button type="button" class="ai-remove-photo-btn" id="aiRemovePhotoBtn">Remove photo</button>
                </div>
              </div>
            </div>
          </div>

          <div class="ai-form-group" style="display:flex; align-items:center; gap:10px;">
            <input type="checkbox" id="aiAccessories" checked style="accent-color: var(--color-rose); width:18px; height:18px;">
            <label for="aiAccessories" style="font-size:0.86rem; color:var(--color-cream); cursor:pointer;">
              Includes all original cables, boxes, or components
            </label>
          </div>

          <button type="button" class="ai-calc-btn" id="aiCalcBtn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path></svg>
            Estimate Fair Student Price
          </button>

          <!-- Interactive Output Box -->
          <div class="ai-output-box" id="aiOutputBox">
            <div class="ai-output-header">
              <span style="font-size:0.8rem; text-transform:uppercase; letter-spacing:0.06em; color:var(--color-lavender);">Suggested Fair Range</span>
              <span class="ai-badge-fair">✓ Highly Recommended</span>
            </div>
            <div class="ai-result-range" id="aiResultRange">450 – 550 EGP</div>
            
            <div class="ai-bar-visual">
              <div class="ai-bar-fill" id="aiBarFill"></div>
            </div>
            <div class="ai-bar-labels">
              <span>Low (Quick Sale)</span>
              <span>Fair Market Sweetspot</span>
              <span>High (Like New)</span>
            </div>

            <div class="ai-explanation-text" id="aiExplanationText">
              <strong>Recommendation:</strong> Asking around <strong>480 EGP</strong> is estimated to sell within <strong>48 hours</strong> on campus.
              <br><span style="color: var(--color-lavender); font-size: 0.78rem;">Based on 8 verified student sales in GUC, Cairo Univ, and Ain Shams in the last 30 days.</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       How It Works Steps
       ========================================================================= -->
  <section class="how-it-works-section" id="howItWorksSection">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Simple &amp; Seamless</span>
        <h2 class="section-title">How <span>Second Chance</span> Works</h2>
        <p class="section-desc">
          Four easy steps to rehome course materials and put extra money back into your student pocket.
        </p>
      </div>

      <div class="steps-grid">
        <!-- Step 1 -->
        <div class="step-card">
          <span class="step-number">01</span>
          <div class="step-icon-wrap">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>
          </div>
          <h3>Snap &amp; List in 60s</h3>
          <p>Take quick photos of your gear, choose its condition, and view the AI fair price estimate to set a competitive asking price.</p>
        </div>

        <!-- Step 2 -->
        <div class="step-card">
          <span class="step-number">02</span>
          <div class="step-icon-wrap">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
          </div>
          <h3>Chat &amp; Agree on Terms</h3>
          <p>Receive offers from fellow students and coordinate your on-campus meetup location and time between lectures.</p>
        </div>

        <!-- Step 3 -->
        <div class="step-card">
          <span class="step-number">03</span>
          <div class="step-icon-wrap">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
          </div>
          <h3>Campus Meetup</h3>
          <p>Meet up safely between lectures at the campus cafeteria or the campus library to inspect the physical condition.</p>
        </div>

        <!-- Step 4 -->
        <div class="step-card">
          <span class="step-number">04</span>
          <div class="step-icon-wrap">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
          </div>
          <h3>Inspect &amp; Rate Peer</h3>
          <p>Inspect your course gear in person, complete your exchange smoothly, and leave a star rating to build campus trust.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       Student Testimonials Section
       ========================================================================= -->
  <section class="testimonials-section" id="testimonialsSection">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Campus Stories</span>
        <h2 class="section-title">Loved by <span>University Students</span></h2>
        <p class="section-desc">
          See how students save money on books, electronics, lab equipment, art supplies, and accessories every semester.
        </p>
      </div>

      <?php if ($reviewFlash !== ''): ?>
        <div role="status" style="max-width:640px; margin:0 auto 24px; padding:12px 18px; border-radius:10px; background:#e9f3eb; color:#25452e; font-size:0.9rem; font-weight:600; text-align:center;">
          <?= escape($reviewFlash) ?>
        </div>
      <?php endif; ?>

      <div class="testimonials-grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));">
        <?php foreach ($reviews as $review): ?>
          <?php $initial = mb_strtoupper(mb_substr($review['name'], 0, 1, 'UTF-8'), 'UTF-8'); ?>
          <div class="testimonial-card">
            <p class="testimonial-quote">
              "<?= escape($review['quote']) ?>"
            </p>
            <div class="student-author" style="justify-content: space-between; width: 100%;">
              <div style="display:flex; align-items:center; gap:12px;">
                <div class="student-avatar"><?= escape($initial) ?></div>
                <div class="student-info">
                  <h4><?= escape($review['name']) ?></h4>
                </div>
              </div>
              <?php if (!empty($review['can_edit']) && $review['id'] !== ''): ?>
                <button
                  type="button"
                  class="btn btn-secondary btn-sm edit-review-btn"
                  data-review-id="<?= escape($review['id']) ?>"
                  data-review-name="<?= escape($review['name']) ?>"
                  data-review-quote="<?= escape($review['quote']) ?>"
                  style="padding:5px 12px; font-size:0.78rem;"
                >
                  Edit
                </button>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div style="text-align:center; margin-top:32px;">
        <button type="button" class="btn btn-secondary btn-lg" id="toggleReviewFormBtn" aria-expanded="<?= $showReviewForm ? 'true' : 'false' ?>" aria-controls="addReviewCard">
          + Add a Review
        </button>
      </div>

      <div id="addReviewCard" <?= $showReviewForm ? '' : 'hidden' ?> style="max-width:620px; margin:24px auto 0; background:var(--color-cream-soft); border:1px solid rgba(154, 140, 152, 0.25); border-radius:var(--radius-md); padding:26px;">
        <h3 id="reviewFormHeading" style="margin:0 0 14px; font-size:1.15rem; font-weight:800; color:var(--color-primary);">
          <?= $editReviewId !== '' ? 'Edit Your Review' : 'Share Your Campus Experience' ?>
        </h3>

        <?php if ($reviewErrors): ?>
          <div role="alert" style="margin-bottom:14px; padding:12px 16px; border-radius:8px; background:#f9e9eb; color:#84293a; font-size:0.86rem;">
            <ul style="margin:0; padding-left:18px;">
              <?php foreach ($reviewErrors as $err): ?>
                <li><?= escape($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" action="index.php#testimonialsSection" id="reviewForm" style="display:grid; gap:14px;">
          <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="action" id="reviewActionInput" value="<?= $editReviewId !== '' ? 'edit_review' : 'add_review' ?>">
          <input type="hidden" name="review_id" id="reviewIdInput" value="<?= escape($editReviewId) ?>">

          <div>
            <label for="reviewerName" style="display:block; margin-bottom:6px; font-size:0.84rem; font-weight:700; color:var(--color-primary);">Your Name *</label>
            <input type="text" id="reviewerName" name="reviewer_name" value="<?= escape($reviewName) ?>" minlength="2" maxlength="60" required placeholder="e.g. Omar Adel" style="width:100%; box-sizing:border-box; padding:10px 12px; border:1px solid rgba(154, 140, 152, 0.35); border-radius:8px; background:#fff; font:inherit; font-size:0.9rem;">
          </div>

          <div>
            <label for="reviewQuote" style="display:block; margin-bottom:6px; font-size:0.84rem; font-weight:700; color:var(--color-primary);">Your Review *</label>
            <textarea id="reviewQuote" name="review_quote" rows="3" minlength="10" maxlength="500" required placeholder="Tell fellow students about your experience on Second Chance..." style="width:100%; box-sizing:border-box; padding:10px 12px; border:1px solid rgba(154, 140, 152, 0.35); border-radius:8px; background:#fff; font:inherit; font-size:0.9rem; resize:vertical;"><?= escape($reviewQuote) ?></textarea>
          </div>

          <div style="display:flex; justify-content:flex-end; gap:10px;">
            <button type="button" class="btn btn-secondary btn-sm" id="cancelReviewFormBtn">Cancel</button>
            <button type="submit" class="btn btn-primary btn-sm" id="reviewSubmitBtn">
              <?= $editReviewId !== '' ? 'Save Changes' : 'Post Review' ?>
            </button>
          </div>
        </form>
      </div>
    </div>
  </section>

  <script>
  (function () {
    const toggleBtn = document.getElementById('toggleReviewFormBtn');
    const cancelBtn = document.getElementById('cancelReviewFormBtn');
    const reviewCard = document.getElementById('addReviewCard');
    const formHeading = document.getElementById('reviewFormHeading');
    const actionInput = document.getElementById('reviewActionInput');
    const idInput = document.getElementById('reviewIdInput');
    const nameInput = document.getElementById('reviewerName');
    const quoteInput = document.getElementById('reviewQuote');
    const submitBtn = document.getElementById('reviewSubmitBtn');
    const defaultName = <?= json_encode(isLoggedIn() ? ($_SESSION['full_name'] ?? $_SESSION['fname'] ?? '') : '') ?>;

    if (!toggleBtn || !reviewCard) return;

    function setAddMode() {
      if (formHeading) formHeading.textContent = 'Share Your Campus Experience';
      if (actionInput) actionInput.value = 'add_review';
      if (idInput) idInput.value = '';
      if (nameInput) nameInput.value = defaultName;
      if (quoteInput) quoteInput.value = '';
      if (submitBtn) submitBtn.textContent = 'Post Review';
    }

    toggleBtn.addEventListener('click', function () {
      const isEditing = actionInput && actionInput.value === 'edit_review';
      if (isEditing && !reviewCard.hidden) {
        setAddMode();
        if (quoteInput) quoteInput.focus();
        return;
      }

      const willOpen = reviewCard.hidden;
      if (willOpen) {
        setAddMode();
      }
      reviewCard.hidden = !willOpen;
      toggleBtn.setAttribute('aria-expanded', String(willOpen));
      if (willOpen && nameInput) {
        nameInput.focus();
      }
    });

    document.querySelectorAll('.edit-review-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (formHeading) formHeading.textContent = 'Edit Your Review';
        if (actionInput) actionInput.value = 'edit_review';
        if (idInput) idInput.value = btn.dataset.reviewId || '';
        if (nameInput) nameInput.value = btn.dataset.reviewName || '';
        if (quoteInput) quoteInput.value = btn.dataset.reviewQuote || '';
        if (submitBtn) submitBtn.textContent = 'Save Changes';

        reviewCard.hidden = false;
        toggleBtn.setAttribute('aria-expanded', 'true');
        reviewCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        if (quoteInput) quoteInput.focus();
      });
    });

    if (cancelBtn) {
      cancelBtn.addEventListener('click', function () {
        reviewCard.hidden = true;
        toggleBtn.setAttribute('aria-expanded', 'false');
        setAddMode();
      });
    }
  })();
  </script>

  <!-- =========================================================================
       Call To Action Banner (CTA)
       ========================================================================= -->
  <section class="cta-banner-section">
    <div class="container">
      <div class="cta-box">
        <span class="top-bar-badge" style="background:rgba(201,173,167,0.25); color:var(--color-rose);">
          🎓 Start Saving Today
        </span>
        <h2>
          Have used course items sitting on your desk?<br>
          <span>Give them a second life.</span>
        </h2>
        <p>
          Turn your completed course kits, reference books, and tools into cash for next semester. It takes less than 60 seconds to list.
        </p>
        <div class="cta-buttons">
          <a href="product-form.php" class="btn btn-accent btn-lg">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
            Post a Listing Now
          </a>
          <a href="index.php#showcaseSection" class="btn btn-secondary btn-lg" style="background:rgba(255,255,255,0.1); color:#fff; border-color:rgba(255,255,255,0.3);">
            Browse Campus Gear
          </a>
        </div>
      </div>
    </div>
  </section>

  <!-- Modular Footer Component with Chatbot & Modals -->
  <?php include 'includes/footer.php'; ?>

  <!-- Main JavaScript File -->
  <script src="assets/script.js"></script>
</body>

</html>

