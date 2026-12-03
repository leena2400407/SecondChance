<!-- Site Footer -->
<footer class="site-footer" style="padding: 36px 0 20px;">
  <div class="container">
    <div class="footer-grid" style="gap: 28px; margin-bottom: 24px; align-items: start;">
      <!-- Col 1: About Second Chance -->
      <div class="footer-col-about" style="gap: 10px;">
        <div class="brand-logo" style="text-decoration:none;">
          <div class="logo-symbol">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
              <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
              <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
              <path d="M12 6v6"></path>
              <path d="M9 9h6"></path>
            </svg>
          </div>
          <span class="footer-logo-title" style="font-size: 1.2rem;">Second<span>Chance</span></span>
        </div>
        <p class="footer-about-text" style="font-size: 0.84rem; line-height: 1.5; margin: 0;">
          A peer-to-peer marketplace for students to buy, sell, and pass forward course books, calculators, and lab gear.
        </p>
      </div>

      <!-- Col 2: Marketplace Links -->
      <div class="footer-col">
        <h4 style="font-size: 0.82rem; margin-bottom: 12px;">Marketplace</h4>
        <ul class="footer-links" style="display: grid; gap: 8px; font-size: 0.85rem;">
          <li><a href="index.php#showcaseSection">Browse Listings</a></li>
          <li><a href="index.php#categoriesSection">Categories</a></li>
          <li><a href="product-form.php">Post a Listing</a></li>
          <li><a href="index.php#aiPriceSection">AI Fair Price Tool</a></li>
        </ul>
      </div>

      <!-- Col 3: Account -->
      <div class="footer-col">
        <h4 style="font-size: 0.82rem; margin-bottom: 12px;">Account</h4>
        <ul class="footer-links" style="display: grid; gap: 8px; font-size: 0.85rem;">
          <li><a href="login.php">Login</a></li>
          <li><a href="signup.php">Create Account</a></li>
          <li><a href="seller.php">Seller Portal</a></li>
          <li><a href="chat.php">Messages</a></li>
        </ul>
      </div>

      <!-- Col 4: Support & Safety -->
      <div class="footer-col">
        <h4 style="font-size: 0.82rem; margin-bottom: 12px;">Safety &amp; Guide</h4>
        <ul class="footer-links" style="display: grid; gap: 8px; font-size: 0.85rem;">
          <li><a href="index.php#howItWorksSection">How It Works</a></li>
          <li><a href="index.php#testimonialsSection">Student Reviews</a></li>
          <li><a href="profile.php">My Profile</a></li>
        </ul>
      </div>
    </div>

    <!-- Footer Bottom Row -->
    <div class="footer-bottom" style="padding-top: 16px; font-size: 0.8rem;">
      <div>
        &copy; <?= date('Y') ?> <strong>Second Chance</strong>. All rights reserved.
      </div>
      <div style="display:flex; gap:18px; align-items:center;">
        <a href="#" style="color:var(--color-lavender); font-size:0.8rem; text-decoration:none;">Privacy Policy</a>
        <a href="#" style="color:var(--color-lavender); font-size:0.8rem; text-decoration:none;">Terms of Use</a>
      </div>
    </div>
  </div>
</footer>

<!-- Floating Chatbot Assistant Widget ("chat_bot") -->
<div class="chatbot-launcher">
  <button class="chatbot-btn" id="chatbotToggle" aria-label="Open Second Chance Campus AI Chatbot" title="Ask Second Chance AI Assistant">
    <span class="chatbot-pulse-dot"></span>
    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
    </svg>
  </button>
</div>

<div class="chatbot-window" id="chatbotWindow" role="region" aria-label="Campus Chatbot Assistant">
  <div class="chatbot-header">
    <div class="chatbot-header-info">
      <div class="chatbot-header-avatar">SC</div>
      <div>
        <div class="chatbot-header-name">Second Chance AI</div>
        <div class="chatbot-header-status">● Active Campus Guide</div>
      </div>
    </div>
    <button id="chatbotClose" style="color:var(--color-cream); font-size:1.4rem; padding:4px;" aria-label="Close Chat">&times;</button>
  </div>

  <div class="chatbot-body" id="chatbotBody">
    <div class="chat-bubble chat-bubble-bot">
      👋 Hey there! I'm your Second Chance campus assistant. How can I help you today?
    </div>
    <div class="chatbot-chips">
      <button class="chatbot-chip" onclick="handleChatbotChip('pickup')">📍 Safe Meetups</button>
      <button class="chatbot-chip" onclick="handleChatbotChip('price')">✨ AI Fair Price</button>
      <button class="chatbot-chip" type="button" onclick="handleChatbotChip('categories')">📦 Product Categories</button>
      <button class="chatbot-chip" onclick="handleChatbotChip('how')">🔍 How to Buy</button>
    </div>
  </div>

  <div class="chatbot-footer">
    <input type="text" id="chatbotInput" class="chatbot-input" placeholder="Ask about items, meetups, fair pricing...">
    <button id="chatbotSend" class="chatbot-send-btn" aria-label="Send Message">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
    </button>
  </div>
</div>

