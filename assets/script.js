/**
 * Second Chance - Campus Pre-Loved Marketplace
 * Interactive Frontend JavaScript
 */

document.addEventListener('DOMContentLoaded', function () {
  window.SC_PRODUCTS = window.SC_PRODUCTS || [];

  // --------------------------------------------------------------------------
  // AI Fair Price Suggestion Demo Widget
  // Standout Feature from Project Prompt
  // --------------------------------------------------------------------------
  const aiItemSelect = document.getElementById('aiItemSelect');
  const aiCalcBtn = document.getElementById('aiCalcBtn');
  const aiOutputBox = document.getElementById('aiOutputBox');
  const aiResultRange = document.getElementById('aiResultRange');
  const aiExplanationText = document.getElementById('aiExplanationText');
  const aiBarFill = document.getElementById('aiBarFill');

  // Benchmark Price Data for College Marketplace
  const priceEstimates = {
    arduino_uno: {
      name: "Arduino Uno Rev3 Starter Kit",
      base: 450,
      min: 400,
      max: 560,
      salesCount: 8,
      unis: "GUC, Cairo University, Ain Shams"
    },
    casio_991: {
      name: "Casio fx-991EX Scientific Calculator",
      base: 440,
      min: 410,
      max: 490,
      salesCount: 15,
      unis: "AUC, Cairo University, Helwan"
    },
    ti84_calc: {
      name: "TI-84 Plus Graphing Calculator",
      base: 1950,
      min: 1800,
      max: 2200,
      salesCount: 5,
      unis: "GUC & AUC Engineering"
    },
    stewart_calc: {
      name: "Stewart Calculus 8th/9th Edition",
      base: 250,
      min: 210,
      max: 290,
      salesCount: 12,
      unis: "Engineering & Science Faculties"
    },
    medical_coat: {
      name: "Medical Cotton Lab Coat + Dissection Kit",
      base: 320,
      min: 280,
      max: 360,
      salesCount: 10,
      unis: "Kasr Al Ainy & Ain Shams Medicine"
    },
    architecture_set: {
      name: "Rotring Technical Pens & 90cm T-Square",
      base: 480,
      min: 440,
      max: 540,
      salesCount: 7,
      unis: "Applied Arts & Architecture Hubs"
    },
    raspberry_pi: {
      name: "Raspberry Pi 4 Model B (4GB RAM)",
      base: 1800,
      min: 1650,
      max: 1980,
      salesCount: 6,
      unis: "Computer & AI Faculties"
    }
  };

  if (aiCalcBtn && aiItemSelect) {
    aiCalcBtn.addEventListener('click', function () {
      const selectedKey = aiItemSelect.value;
      const conditionRadio = document.querySelector('input[name="ai_condition"]:checked');
      const condition = conditionRadio ? conditionRadio.value : 'like_new';
      const hasAccessories = document.getElementById('aiAccessories') ? document.getElementById('aiAccessories').checked : true;

      const itemData = priceEstimates[selectedKey] || priceEstimates.arduino_uno;

      // Condition multipliers
      let multiplier = 1.0;
      if (condition === 'new') multiplier = 1.15;
      else if (condition === 'like_new') multiplier = 1.0;
      else if (condition === 'good') multiplier = 0.85;
      else if (condition === 'fair') multiplier = 0.70;

      if (!hasAccessories) multiplier *= 0.90;

      const calculatedMin = Math.round((itemData.min * multiplier) / 10) * 10;
      const calculatedMax = Math.round((itemData.max * multiplier) / 10) * 10;
      const calculatedSweetSpot = Math.round(((calculatedMin + calculatedMax) / 2) / 10) * 10;

      // Animate calculation state
      aiCalcBtn.innerHTML = `
        <svg class="spin-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
          <circle cx="12" cy="12" r="10" stroke-opacity="0.25"></circle>
          <path d="M12 2a10 10 0 0 1 10 10"></path>
        </svg>
        Analyzing College Transactions...
      `;
      aiCalcBtn.disabled = true;

      setTimeout(() => {
        aiCalcBtn.innerHTML = `
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path></svg>
          Re-Calculate Fair Price
        `;
        aiCalcBtn.disabled = false;

        if (aiResultRange) {
          aiResultRange.textContent = `${calculatedMin} – ${calculatedMax} EGP`;
        }
        if (aiExplanationText) {
          aiExplanationText.innerHTML = `
            <strong>Recommendation:</strong> Asking around <strong>${calculatedSweetSpot} EGP</strong> is estimated to sell within <strong>48 hours</strong> on campus.
            <br><span style="color: var(--color-lavender); font-size: 0.78rem;">Based on ${itemData.salesCount} verified student transactions in ${itemData.unis} during the last 30 days.</span>
          `;
        }
        if (aiBarFill) {
          aiBarFill.style.width = `${Math.min(95, Math.max(35, multiplier * 65))}%`;
        }
        showToast(`AI calculated fair price: ${calculatedMin}–${calculatedMax} EGP`);
      }, 450);
    });
  }

  // --------------------------------------------------------------------------
  // AI Photo Upload Dropzone
  // --------------------------------------------------------------------------
  const aiPhotoDropzone  = document.getElementById('aiPhotoDropzone');
  const aiPhotoInput     = document.getElementById('aiPhotoInput');
  const aiUploadEmpty    = document.getElementById('aiUploadEmpty');
  const aiUploadPreview  = document.getElementById('aiUploadPreview');
  const aiPreviewImg     = document.getElementById('aiPreviewImg');
  const aiPreviewName    = document.getElementById('aiPreviewName');
  const aiRemovePhotoBtn = document.getElementById('aiRemovePhotoBtn');

  let aiHasPhoto = false;

  function showPhotoPreview(file) {
    if (!file || !file.type.startsWith('image/')) {
      showToast('Please upload a valid image file.');
      return;
    }
    const reader = new FileReader();
    reader.onload = function (e) {
      if (aiPreviewImg)    aiPreviewImg.src           = e.target.result;
      if (aiPreviewName)   aiPreviewName.textContent  = file.name;
      if (aiUploadEmpty)   aiUploadEmpty.style.display   = 'none';
      if (aiUploadPreview) aiUploadPreview.style.display = 'flex';
      aiHasPhoto = true;
    };
    reader.readAsDataURL(file);
  }

  function clearPhotoPreview() {
    if (aiPreviewImg)    aiPreviewImg.src             = '';
    if (aiPreviewName)   aiPreviewName.textContent    = '';
    if (aiUploadEmpty)   aiUploadEmpty.style.display  = 'flex';
    if (aiUploadPreview) aiUploadPreview.style.display = 'none';
    if (aiPhotoInput)    aiPhotoInput.value           = '';
    aiHasPhoto = false;
  }

  if (aiPhotoDropzone) {
    // Click on dropzone → trigger file picker (ignore clicks on the remove button)
    aiPhotoDropzone.addEventListener('click', function (e) {
      if (aiRemovePhotoBtn && (e.target === aiRemovePhotoBtn || aiRemovePhotoBtn.contains(e.target))) return;
      aiPhotoInput && aiPhotoInput.click();
    });

    // File chosen via picker
    if (aiPhotoInput) {
      aiPhotoInput.addEventListener('change', function () {
        if (this.files && this.files[0]) {
          showPhotoPreview(this.files[0]);
        }
      });
    }

    // Drag & drop handlers
    aiPhotoDropzone.addEventListener('dragover', function (e) {
      e.preventDefault();
      e.stopPropagation();
      aiPhotoDropzone.classList.add('drag-over');
    });

    aiPhotoDropzone.addEventListener('dragleave', function (e) {
      e.preventDefault();
      e.stopPropagation();
      aiPhotoDropzone.classList.remove('drag-over');
    });

    aiPhotoDropzone.addEventListener('drop', function (e) {
      e.preventDefault();
      e.stopPropagation();
      aiPhotoDropzone.classList.remove('drag-over');
      const file = e.dataTransfer.files && e.dataTransfer.files[0];
      if (file) showPhotoPreview(file);
    });
  }

  // Remove photo button
  if (aiRemovePhotoBtn) {
    aiRemovePhotoBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      clearPhotoPreview();
    });
  }

  // Patch AI calc button to show photo note when a photo is attached
  if (aiCalcBtn && aiExplanationText) {
    aiCalcBtn.addEventListener('click', function () {
      if (aiHasPhoto) {
        setTimeout(function () {
          let photoNote = aiExplanationText.querySelector('.photo-note');
          if (!photoNote) {
            photoNote = document.createElement('span');
            photoNote.className = 'photo-note';
            photoNote.style.cssText = 'display:block; color:var(--color-mauve); font-size:0.78rem; margin-top:6px;';
            aiExplanationText.appendChild(photoNote);
          }
          photoNote.innerHTML = '📷 Product photo analyzed — condition estimate refined.';
        }, 460);
      } else {
        const existing = aiExplanationText.querySelector('.photo-note');
        if (existing) existing.remove();
      }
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