/**
 * Second Chance - Campus Pre-Loved Marketplace
 * Interactive Frontend JavaScript
 */

document.addEventListener('DOMContentLoaded', function () {
  window.SC_PRODUCTS = window.SC_PRODUCTS || [];

  const priceButton = document.getElementById('aiCalcBtn');
  if (priceButton) {
    const result = document.getElementById('aiResultRange');
    const explanation = document.getElementById('aiExplanationText');
    const format = new Intl.NumberFormat('en-EG', { maximumFractionDigits: 2 });

    const nameInput = document.getElementById('aiItemName');
    const photoInput = document.getElementById('aiItemPhoto');
    const byName = document.getElementById('aiFindName');
    const byPhoto = document.getElementById('aiFindPhoto');
    const matchStatus = document.getElementById('aiMatchStatus');
    const matches = document.getElementById('aiProductMatches');
    let confirmedItem = null;
    let catalogPromise;
    let busy = false;

    async function request(fields) {
      const response = await fetch('price-check.php', { method: 'POST', body: fields });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'AI Price Check request failed.');
      return data;
    }

    function getCatalog() {
      if (!catalogPromise) {
        catalogPromise = request(new URLSearchParams({action:'catalog'})).then(data => data.products);
        catalogPromise.catch(() => { catalogPromise = null; });
      }
      return catalogPromise;
    }

    function clearSelection() {
      confirmedItem = null;
      priceButton.disabled = true;
      matches.replaceChildren();
      result.textContent = '';
      explanation.textContent = 'Select an item and condition to get a demo estimate.';
      matchStatus.textContent = '';
    }

    function setBusy(value) {
      busy = value;
      byName.disabled = byPhoto.disabled = nameInput.disabled = photoInput.disabled = value;
      priceButton.disabled = value || !confirmedItem;
      for (const control of document.querySelectorAll('input[name="ai_condition"], #aiAccessories')) control.disabled = value;
    }

    function showMatches(products) {
      for (const product of products) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'ai-calc-btn';
        button.textContent = 'Confirm ' + product.label;
        button.addEventListener('click', () => {
          if (busy) return;
          confirmedItem = product.id;
          matchStatus.textContent = 'Confirmed: ' + product.label;
          matches.replaceChildren();
          priceButton.disabled = false;
        });
        matches.append(button);
      }
    }

    async function identify(photoMode) {
      if (busy) return;
      clearSelection();
      const file = photoInput.files[0];
      const name = nameInput.value.trim();
      if (photoMode ? !file : !name) {
        matchStatus.textContent = photoMode ? 'Choose a photo first.' : 'Enter a product name first.';
        return;
      }
      setBusy(true);
      matchStatus.textContent = photoMode ? 'Preparing browser AI (first run downloads the model)…' : 'Looking for the product…';
      try {
        if (photoMode) {
          const {identifyPhoto} = await import('./product-vision.js');
          const catalog = await getCatalog();
          const answer = await identifyPhoto(file, message => { matchStatus.textContent = message; });
          matchStatus.textContent = answer.message;
          const products = answer.ids.filter(id => Object.hasOwn(catalog,id)).map(id => ({id,label:catalog[id]}));
          showMatches(products);
        } else {
          const data = await request(new URLSearchParams({action:'identify',name}));
          matchStatus.textContent = data.matches.length ? 'Confirm the matching product before estimating.' : 'No supported model matched. Try the exact product name.';
          showMatches(data.matches);
        }
      } catch (error) {
        matchStatus.textContent = (error.message || 'Recognition failed.') + (photoMode ? ' Try name search if recognition is unavailable.' : '');
      } finally { setBusy(false); }
    }

    byName.addEventListener('click', () => identify(false));
    byPhoto.addEventListener('click', () => identify(true));
    nameInput.addEventListener('input', clearSelection);
    photoInput.addEventListener('change', clearSelection);
    for (const control of document.querySelectorAll('input[name="ai_condition"], #aiAccessories')) {
      control.addEventListener('change', () => {result.textContent = ''; explanation.textContent = 'Click Estimate to update the price.';});
    }

    priceButton.addEventListener('click', async function () {
      if (!confirmedItem || busy) return;
      const fields = new URLSearchParams({
        item: confirmedItem,
        condition: document.querySelector('input[name="ai_condition"]:checked').value,
        accessories: document.getElementById('aiAccessories').checked ? '1' : '0'
      });
      setBusy(true);
      result.textContent = '';
      explanation.textContent = 'Calculating estimate…';
      try {
        const data = await request(fields);
        result.textContent = format.format(data.estimate) + ' EGP';
        explanation.textContent = '';
      } catch (error) {
        explanation.textContent = error.message || 'Could not reach the price estimator. Please try again.';
      } finally { setBusy(false); }
    });
  }

  // --------------------------------------------------------------------------
  // Toast Notification System
  // --------------------------------------------------------------------------
  function showToast(message) {
    let toast = document.getElementById('toastNotice');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'toastNotice';
      toast.className = 'toast-notice';
      document.body.appendChild(toast);
    }
    toast.innerHTML = `
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
      <span>${message}</span>
    `;
    toast.classList.add('show');
    clearTimeout(window.toastTimer);
    window.toastTimer = setTimeout(() => {
      toast.classList.remove('show');
    }, 3200);
  }
  window.showToast = showToast;

  // --------------------------------------------------------------------------
  // Floating Campus Chatbot Assistant ("chat_bot")
  // --------------------------------------------------------------------------
  const chatbotToggle = document.getElementById('chatbotToggle');
  const chatbotWindow = document.getElementById('chatbotWindow');
  const chatbotClose = document.getElementById('chatbotClose');
  const chatbotBody = document.getElementById('chatbotBody');
  const chatbotInput = document.getElementById('chatbotInput');
  const chatbotSend = document.getElementById('chatbotSend');

  if (chatbotToggle && chatbotWindow) {
    chatbotToggle.addEventListener('click', function () {
      chatbotWindow.classList.toggle('open');
      if (chatbotWindow.classList.contains('open') && chatbotInput) {
        setTimeout(() => chatbotInput.focus(), 300);
      }
    });
  }

  if (chatbotClose && chatbotWindow) {
    chatbotClose.addEventListener('click', function () {
      chatbotWindow.classList.remove('open');
    });
  }

  const botResponses = {
    pickup: "📍 Safe campus meetups happen right inside your university! Popular safe spots are the Central Library entrance, the Main Cafeteria, or Student Union halls. You can inspect the item in person before completing the sale.",
    price: "✨ Our AI Fair Price Suggestion analyzes completed sales for the exact same book edition or hardware model across Egyptian universities (AUC, GUC, Cairo Univ, Ain Shams). It suggests a balanced range so you never get underpaid or overcharged!",
    categories: "📦 We organize listings into 5 product categories: Art and Architecture Supplies, Books and Notes, Electronics and Calculators, Lab Equipment, and University Accessories.",
    how: "🔍 You can browse or filter items by category, click any listing to view full details, and message the student seller to arrange a safe campus meetup!",
    default: "👋 I'm your Second Chance campus assistant! You can ask me about safe campus pickup spots, product categories, or how the AI price suggestion works."
  };

  window.handleChatbotChip = function (topic) {
    let questionText = "";
    let replyText = "";

    if (topic === 'pickup') {
      questionText = "How do safe campus meetups work?";
      replyText = botResponses.pickup;
    } else if (topic === 'price') {
      questionText = "How does the AI fair price work?";
      replyText = botResponses.price;
    } else if (topic === 'majors' || topic === 'categories') {
      questionText = "Which product categories are available?";
      replyText = botResponses.categories;
    } else if (topic === 'how') {
      questionText = "How do I buy an item on campus?";
      replyText = botResponses.how;
    }

    addChatMessage(questionText, 'user');
    showTypingAndReply(replyText);
  };

  if (chatbotSend && chatbotInput) {
    const handleSend = function () {
      const text = chatbotInput.value.trim();
      if (!text) return;
      addChatMessage(text, 'user');
      chatbotInput.value = '';

      const lower = text.toLowerCase();
      let reply = botResponses.default;
      if (lower.includes('pickup') || lower.includes('meet') || lower.includes('safe') || lower.includes('campus')) {
        reply = botResponses.pickup;
      } else if (lower.includes('price') || lower.includes('ai') || lower.includes('suggest') || lower.includes('cost')) {
        reply = botResponses.price;
      } else if (lower.includes('categor') || lower.includes('book') || lower.includes('lab') || lower.includes('elect')) {
        reply = botResponses.categories;
      } else if (lower.includes('buy') || lower.includes('order') || lower.includes('how') || lower.includes('offer')) {
        reply = botResponses.how;
      }

      showTypingAndReply(reply);
    };

    chatbotSend.addEventListener('click', handleSend);
    chatbotInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') handleSend();
    });
  }

  function addChatMessage(text, sender) {
    if (!chatbotBody) return;
    const bubble = document.createElement('div');
    bubble.className = `chat-bubble chat-bubble-${sender}`;
    bubble.textContent = text;
    chatbotBody.appendChild(bubble);
    chatbotBody.scrollTop = chatbotBody.scrollHeight;
  }

  function showTypingAndReply(replyText) {
    if (!chatbotBody) return;
    const typingBubble = document.createElement('div');
    typingBubble.className = 'chat-bubble chat-bubble-bot';
    typingBubble.innerHTML = `<em>Thinking...</em>`;
    chatbotBody.appendChild(typingBubble);
    chatbotBody.scrollTop = chatbotBody.scrollHeight;

    setTimeout(() => {
      typingBubble.textContent = replyText;
      chatbotBody.scrollTop = chatbotBody.scrollHeight;
    }, 450);
  }

  // --------------------------------------------------------------------------
  // Hero Product Slideshow Controls & Auto-Rotation
  // --------------------------------------------------------------------------
  const heroSlides = document.querySelectorAll('.hero-slide');
  const slideDots = document.querySelectorAll('.slide-dot');
  const slidePrevBtn = document.getElementById('slidePrevBtn');
  const slideNextBtn = document.getElementById('slideNextBtn');
  const slideCounter = document.getElementById('slideCounter');
  const heroSlideshow = document.getElementById('heroSlideshow');
  let currentSlide = 0;
  let slideInterval = null;

  function showSlide(index) {
    if (!heroSlides.length) return;
    if (index < 0) currentSlide = heroSlides.length - 1;
    else if (index >= heroSlides.length) currentSlide = 0;
    else currentSlide = index;

    heroSlides.forEach((slide, idx) => {
      slide.classList.toggle('active', idx === currentSlide);
    });

    slideDots.forEach((dot, idx) => {
      dot.classList.toggle('active', idx === currentSlide);
    });

    if (slideCounter) {
      slideCounter.innerHTML = `<span style="color:var(--color-primary); font-weight:800;">${currentSlide + 1} / ${heroSlides.length}</span> • Campus Product Showcase`;
    }
  }

  function startSlideshow() {
    if (slideInterval) clearInterval(slideInterval);
    slideInterval = setInterval(() => {
      showSlide(currentSlide + 1);
    }, 4000);
  }

  function stopSlideshow() {
    if (slideInterval) clearInterval(slideInterval);
  }

  if (slidePrevBtn) {
    slidePrevBtn.addEventListener('click', () => {
      showSlide(currentSlide - 1);
      startSlideshow();
    });
  }

  if (slideNextBtn) {
    slideNextBtn.addEventListener('click', () => {
      showSlide(currentSlide + 1);
      startSlideshow();
    });
  }

  slideDots.forEach(dot => {
    dot.addEventListener('click', function () {
      const idx = parseInt(this.getAttribute('data-slide'), 10);
      showSlide(idx);
      startSlideshow();
    });
  });

  if (heroSlideshow) {
    heroSlideshow.addEventListener('mouseenter', stopSlideshow);
    heroSlideshow.addEventListener('mouseleave', startSlideshow);
  }

  // Start auto-slide
  startSlideshow();
});