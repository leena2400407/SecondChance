<?php
if (!defined('SECONDCHANCE_ROUTE')) {
    http_response_code(404);
    exit;
}
?>
<?php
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
  <style>
    .hero-card-visual,
    #liveProductsGrid .product-image-container {
      height: 230px;
      padding: 12px;
      background: linear-gradient(135deg, #faf7f5 0%, #f1eae6 100%);
      border-bottom: 1px solid rgba(154, 140, 152, 0.14);
    }
    .hero-card-visual img,
    #liveProductsGrid .product-image-container img {
      width: 100%;
      height: 100%;
      object-fit: contain;
      border-radius: 10px;
    }
    .hero-card-body p {
      min-height: 2.8em;
    }
  </style>
</head>
<body>

  <!-- Navigation Bar Component -->
  <?php include 'includes/navbar.php'; ?>

  <!-- =========================================================================
       Hero Section
       ========================================================================= -->
  <section class="hero-section">
    <div class="container">
      <div class="hero-grid"<?= $slideProducts ? '' : ' style="grid-template-columns: 1fr;"' ?>>
        <!-- Hero Left Column -->
        <div class="hero-left">
          <h1 class="hero-title">
            Pass It Forward.<br>
            <em>Save Big</em> on Campus Essentials.
          </h1>

          <p class="hero-subtitle">
            The curated student marketplace to buy and sell textbooks, calculators, electronics kits, and lab gear with fellow students.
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

        <?php if ($slideProducts): ?>
        <!-- Hero Right Column (Dynamic Campus Product Slideshow) -->
        <div class="hero-right">
          <div class="hero-slideshow-container" id="heroSlideshow">
            <!-- Top Controls & Counter -->
            <div class="slideshow-top-meta">
              <span class="slideshow-counter" id="slideCounter">
                <span style="color:var(--color-primary); font-weight:800;">1 / <?= count($slideProducts) ?></span> • Campus Product Showcase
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
              <?php foreach ($slideProducts as $idx => $slideItem): ?>
                <?php
                $slideId = (int) $slideItem['id'];
                $slideCond = $conditionMeta[$slideItem['item_condition']] ?? ['label' => 'Pre-Loved', 'class' => 'badge-condition-good'];
                $slideImage = listingImage($slideItem['image'] ?? '');
                $slideDesc = mb_strimwidth(trim((string) ($slideItem['description'] ?? '')), 0, 120, '...', 'UTF-8');
                ?>
                <div class="hero-slide <?= $idx === 0 ? 'active' : '' ?>" data-index="<?= $idx ?>">
                  <div class="hero-card-header">
                    <span class="hero-card-condition <?= escape($slideCond['class']) ?>"><?= escape($slideCond['label']) ?></span>
                  </div>
                  <div class="hero-card-visual">
                    <?php if ($slideImage): ?>
                      <img src="<?= escape($slideImage) ?>" alt="<?= escape($slideItem['title']) ?>">
                    <?php else: ?>
                      <div style="width:100%; height:100%; display:flex; align-items:center; justify-content:center; color:var(--color-lavender); font-weight:600;">No photo</div>
                    <?php endif; ?>
                  </div>
                  <div class="hero-card-body">
                    <h3><?= escape($slideItem['title']) ?></h3>
                    <p><?= escape($slideDesc) ?></p>
                  </div>
                  <div class="hero-card-footer">
                    <div class="hero-card-price-group">
                      <span class="hero-card-price"><?= number_format((float) $slideItem['price'], 2) ?> EGP</span>
                      <span class="hero-card-old-price" style="text-decoration:none;"><?= escape($slideItem['category_name']) ?></span>
                    </div>
                    <a href="product-details.php?id=<?= $slideId ?>" class="btn btn-primary btn-sm">View Details</a>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <!-- Dots Pagination -->
            <div class="slideshow-dots" id="slideshowDots">
              <?php foreach ($slideProducts as $idx => $slideItem): ?>
                <button class="slide-dot <?= $idx === 0 ? 'active' : '' ?>" data-slide="<?= $idx ?>" aria-label="Slide <?= $idx + 1 ?>"></button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>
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

      <?php wishlistNotice(); ?>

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
          <article
            class="product-card"
            data-id="<?= $itemId ?>"
            data-category-id="<?= $catId ?>"
            data-price="<?= (float) $item['price'] ?>"
          >
            <a href="product-details.php?id=<?= $itemId ?>"
               style="text-decoration:none; color:inherit;">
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
            <?php if (isLoggedIn()): ?>
              <?php wishlistButton($itemId, 'catalog', isset($savedProducts[$itemId]), 'product-wishlist-btn'); ?>
            <?php else: ?>
              <a class="product-wishlist-btn" href="login.php" aria-label="Sign in to save this listing">♡</a>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>

      </div>

      <script>
      (function () {
        const grid = document.getElementById('liveProductsGrid');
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

          sorted.forEach(function (card) {
            const matches = activeCategory === 'all' || card.dataset.categoryId === activeCategory;
            card.hidden = !matches;
            card.style.display = matches ? '' : 'none';
            grid.appendChild(card);
          });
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
            const showcase = document.getElementById('showcaseSection');
            if (showcase) {
              showcase.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
          });
        });

        pills.forEach(function (pill) {
          pill.addEventListener('click', function () {
            selectCategory(pill.getAttribute('data-category'));
          });
        });

        const browseAllBtn = document.getElementById('browseAllListingsBtn');
        if (browseAllBtn) {
          browseAllBtn.addEventListener('click', function (e) {
            e.preventDefault();
            selectCategory('all');
            const showcase = document.getElementById('showcaseSection');
            if (showcase) {
              showcase.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
          });
        }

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
        <a href="index.php#showcaseSection" id="browseAllListingsBtn" class="btn btn-secondary btn-lg">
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
            Get an estimated resale price based on the item, its condition, and included accessories. This demo uses synthetic price examples.
          </p>

          <div class="ai-bullet-list">
            <div class="ai-bullet">
              <div class="ai-bullet-icon">✓</div>
              <div class="ai-bullet-text">
                <h4>Comparable Items</h4>
                <p>A regression model estimates a price from the closest examples for the selected item.</p>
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
                <p>The seller chooses the final asking price.</p>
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
            <div class="ai-live-pulse">Demo data</div>
          </div>

          <div class="ai-form-group">
            <label class="ai-form-label" for="aiItemName">Product name or model</label>
            <input id="aiItemName" class="ai-select" maxlength="200" placeholder="Example: Casio fx-991EX">
            <button type="button" class="ai-calc-btn" id="aiFindName">Find product by name</button>

            <label class="ai-form-label" for="aiItemPhoto">Or upload a photo of the product</label>
            <input id="aiItemPhoto" type="file" accept="image/jpeg,image/png,image/webp">
            <button type="button" class="ai-calc-btn" id="aiFindPhoto">Identify product from photo</button>
            <p id="aiMatchStatus" role="status" aria-live="polite"></p>
            <div id="aiProductMatches"></div>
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

          <div class="ai-form-group" style="display:flex; align-items:center; gap:10px;">
            <input type="checkbox" id="aiAccessories" checked style="accent-color: var(--color-rose); width:18px; height:18px;">
            <label for="aiAccessories" style="font-size:0.86rem; color:var(--color-cream); cursor:pointer;">
              Includes all original cables, boxes, or components
            </label>
          </div>

          <button type="button" class="ai-calc-btn" id="aiCalcBtn" disabled>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path></svg>
            Estimate Fair Student Price
          </button>

          <!-- Interactive Output Box -->
          <div class="ai-output-box" id="aiOutputBox">
            <div class="ai-output-header">
              <span>Estimated price in EGP</span>
            </div>
            <div class="ai-result-range" id="aiResultRange"></div>
            <div class="ai-explanation-text" id="aiExplanationText" role="status">
              Select an item and condition to get a demo estimate.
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

      <?php if ($reviewModerationError !== ''): ?>
      <div role="alert" style="max-width:640px; margin:0 auto 24px; padding:12px 18px; border-radius:10px; background:#fce8e8; color:#a02136; text-align:center;">
        <?= escape($reviewModerationError) ?>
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
              <div style="display:flex; flex-wrap:wrap; gap:8px; justify-content:flex-end;">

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

    <?php if (isAdmin() && $review['id'] !== ''): ?>
        <form
            method="post"
            action="index.php#testimonialsSection"
            style="margin:0;"
            onsubmit="return confirm('Permanently delete this review?');"
        >
            <input type="hidden" name="csrf_token"
                value="<?= escape($_SESSION['csrf_token']) ?>">

            <input type="hidden" name="action"
                value="delete_review">

            <input type="hidden" name="review_id"
                value="<?= escape($review['id']) ?>">

            <button
                type="submit"
                class="btn btn-secondary btn-sm"
                style="padding:5px 12px; font-size:0.78rem; color:#a02136; border-color:#a02136;"
            >
                Delete
            </button>
        </form>
    <?php endif; ?>
  </div>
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

