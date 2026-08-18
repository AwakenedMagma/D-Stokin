(() => {
  'use strict';

  const config = window.aiAssistantConfig || {};
  const form = document.getElementById('aiForm');
  const input = document.getElementById('aiMessage');
  const messages = document.getElementById('aiMessages');
  const sendButton = document.getElementById('aiSendButton');
  const clearButton = document.getElementById('aiClearButton');
  const counter = document.getElementById('aiCharCounter');
  const storeSelect = document.getElementById('aiStoreSelect');
  const storeName = document.getElementById('aiChatStoreName');
  const suggestions = document.getElementById('aiSuggestions');
  const imageInput = document.getElementById('aiImageInput');
  const imageButton = document.getElementById('aiImageButton');
  const imagePreview = document.getElementById('aiImagePreview');
  const imagePreviewImg = document.getElementById('aiImagePreviewImg');
  const imageName = document.getElementById('aiImageName');
  const imageMeta = document.getElementById('aiImageMeta');
  const imageRemove = document.getElementById('aiImageRemove');
  const imageHint = document.getElementById('aiImageHint');

  if (!form || !input || !messages || !sendButton || !counter) return;

  const visionAvailable = Boolean(
    config.providerConfigured &&
    config.visionEnabled &&
    !config.localOnly
  );
  const maxImageBytes = Math.max(512 * 1024, Number(config.visionMaxBytes || 2 * 1024 * 1024));
  const allowedImageTypes = Array.isArray(config.visionAllowedTypes)
    ? config.visionAllowedTypes
    : ['image/jpeg', 'image/png', 'image/webp'];

  let history = [];
  let loading = false;
  let activeStoreId = Number(config.storeId || 0);
  let selectedImageFile = null;
  let selectedPreviewUrl = '';
  const conversationObjectUrls = [];

  const formatBytes = (bytes) => {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 KB';
    if (bytes < 1024 * 1024) return `${Math.ceil(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
  };

  const scrollToBottom = () => {
    messages.scrollTop = messages.scrollHeight;
  };

  const renderSafeMessageText = (element, value) => {
    element.textContent = '';
    const lines = String(value ?? '').split(/\r?\n/);

    lines.forEach((line, lineIndex) => {
      if (lineIndex > 0) element.appendChild(document.createElement('br'));

      let cursor = 0;
      const boldPattern = /\*\*(.+?)\*\*/g;
      let match;
      while ((match = boldPattern.exec(line)) !== null) {
        if (match.index > cursor) {
          element.appendChild(document.createTextNode(line.slice(cursor, match.index)));
        }
        const strong = document.createElement('strong');
        strong.textContent = match[1];
        element.appendChild(strong);
        cursor = match.index + match[0].length;
      }
      if (cursor < line.length) {
        element.appendChild(document.createTextNode(line.slice(cursor)));
      }
    });
  };

  const buildMetaLabel = () => '';

  const appendMessage = (role, text, options = {}) => {
    const item = document.createElement('div');
    item.className = `ai-message ai-message-${role}`;

    const avatar = document.createElement('div');
    avatar.className = 'ai-message-avatar';
    avatar.textContent = role === 'assistant' ? 'AI' : 'Anda';

    const content = document.createElement('div');
    content.className = 'ai-message-content';

    const bubble = document.createElement('div');
    bubble.className = 'ai-message-bubble';

    if (options.imageUrl) {
      const image = document.createElement('img');
      image.className = 'ai-message-image';
      image.src = options.imageUrl;
      image.alt = options.imageName ? `Gambar: ${options.imageName}` : 'Gambar yang dikirim pengguna';
      bubble.appendChild(image);
    }

    if (text) {
      const textBlock = document.createElement('div');
      textBlock.className = 'ai-message-text';
      renderSafeMessageText(textBlock, text);
      bubble.appendChild(textBlock);
    }

    if (options.error) bubble.classList.add('is-error');
    if (options.typing) {
      bubble.classList.add('is-typing');
      bubble.textContent = options.hasImage
        ? 'Menganalisis gambar dan data toko...'
        : 'Menganalisis data toko...';
    }

    content.appendChild(bubble);
    const metaText = buildMetaLabel(options);
    if (metaText) {
      const meta = document.createElement('div');
      meta.className = 'ai-message-meta';
      meta.textContent = metaText;
      content.appendChild(meta);
    }

    item.append(avatar, content);
    messages.appendChild(item);
    scrollToBottom();
    return item;
  };

  const revokeConversationUrls = () => {
    conversationObjectUrls.splice(0).forEach((url) => URL.revokeObjectURL(url));
  };

  const clearSelectedImage = () => {
    selectedImageFile = null;
    if (selectedPreviewUrl) {
      URL.revokeObjectURL(selectedPreviewUrl);
      selectedPreviewUrl = '';
    }
    if (imageInput) imageInput.value = '';
    if (imagePreview) imagePreview.hidden = true;
    if (imagePreviewImg) imagePreviewImg.removeAttribute('src');
    if (imageName) imageName.textContent = 'Gambar';
    if (imageMeta) imageMeta.textContent = '';
  };

  const resetConversation = (customText = '') => {
    history = [];
    messages.innerHTML = '';
    revokeConversationUrls();
    clearSelectedImage();

    appendMessage(
      'assistant',
      customText || `Saya siap membantu menganalisis ${storeName?.textContent || 'toko ini'}. Silakan tanyakan kondisi stok, transaksi, atau kebutuhan restock.`,
      { source: 'local' }
    );
  };

  const setLoading = (state) => {
    loading = state;
    sendButton.disabled = state || !config.hasStores;
    input.disabled = state || !config.hasStores;
    if (imageButton) imageButton.disabled = state || !config.hasStores || !visionAvailable;
    if (imageRemove) imageRemove.disabled = state;
    if (storeSelect) storeSelect.disabled = state || storeSelect.options.length === 0;
    sendButton.textContent = state ? 'Memproses...' : 'Kirim pertanyaan';
  };

  const loadImageElement = (file) => new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const image = new Image();
    image.onload = () => {
      URL.revokeObjectURL(url);
      resolve(image);
    };
    image.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error('Gambar tidak dapat dibaca oleh browser.'));
    };
    image.src = url;
  });

  const canvasToBlob = (canvas, quality) => new Promise((resolve, reject) => {
    canvas.toBlob(
      (blob) => blob ? resolve(blob) : reject(new Error('Browser gagal mengompres gambar.')),
      'image/jpeg',
      quality
    );
  });

  const prepareImageForUpload = async (file) => {
    if (!allowedImageTypes.includes(file.type)) {
      throw new Error('Format gambar harus JPG, PNG, atau WebP.');
    }

    const image = await loadImageElement(file);
    const maxDimension = 1800;
    const maxPixels = 20_000_000;
    const currentPixels = image.naturalWidth * image.naturalHeight;

    if (file.size <= maxImageBytes && currentPixels <= maxPixels) {
      return file;
    }

    const dimensionScale = Math.min(1, maxDimension / Math.max(image.naturalWidth, image.naturalHeight));
    const pixelScale = currentPixels > maxPixels ? Math.sqrt(maxPixels / currentPixels) : 1;
    const scale = Math.min(dimensionScale, pixelScale);
    const width = Math.max(1, Math.round(image.naturalWidth * scale));
    const height = Math.max(1, Math.round(image.naturalHeight * scale));

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d', { alpha: false });
    if (!context) throw new Error('Browser tidak mendukung pemrosesan gambar.');

    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, width, height);
    context.drawImage(image, 0, 0, width, height);

    let blob = await canvasToBlob(canvas, 0.86);
    if (blob.size > maxImageBytes) blob = await canvasToBlob(canvas, 0.74);
    if (blob.size > maxImageBytes) blob = await canvasToBlob(canvas, 0.62);
    if (blob.size > maxImageBytes) {
      throw new Error(`Gambar masih lebih besar dari ${formatBytes(maxImageBytes)} setelah dikompres. Pilih gambar lain.`);
    }

    const baseName = file.name.replace(/\.[^.]+$/, '') || 'gambar';
    return new File([blob], `${baseName}.jpg`, {
      type: 'image/jpeg',
      lastModified: Date.now()
    });
  };

  const selectImage = (file) => {
    if (!file) return;
    if (!visionAvailable) {
      appendMessage('assistant', 'Upload gambar belum tersedia. Pastikan provider eksternal aktif dan AI_VISION_ENABLED=true.', { error: true });
      return;
    }
    if (!allowedImageTypes.includes(file.type)) {
      appendMessage('assistant', 'Format gambar harus JPG, PNG, atau WebP.', { error: true });
      return;
    }

    clearSelectedImage();
    selectedImageFile = file;
    selectedPreviewUrl = URL.createObjectURL(file);
    if (imagePreviewImg) imagePreviewImg.src = selectedPreviewUrl;
    if (imageName) imageName.textContent = file.name || 'gambar';
    if (imageMeta) imageMeta.textContent = `${formatBytes(file.size)} • akan dikompres otomatis bila perlu`;
    if (imagePreview) imagePreview.hidden = false;
  };

  const sendMessage = async (message) => {
    if (loading) return;

    const hasImage = Boolean(selectedImageFile);
    let cleanMessage = message.trim();
    if (!cleanMessage && hasImage) {
      cleanMessage = 'Analisis gambar ini dalam konteks pengelolaan toko saya.';
    }
    if (!cleanMessage && !hasImage) {
      appendMessage('assistant', 'Tulis pertanyaan atau pilih satu gambar terlebih dahulu.', { error: true });
      input.focus();
      return;
    }
    if (hasImage && !visionAvailable) {
      appendMessage('assistant', 'Model atau provider saat ini belum diaktifkan untuk input gambar.', { error: true });
      return;
    }

    const originalImage = selectedImageFile;
    const messageImageUrl = originalImage ? URL.createObjectURL(originalImage) : '';
    if (messageImageUrl) conversationObjectUrls.push(messageImageUrl);

    appendMessage('user', cleanMessage, {
      imageUrl: messageImageUrl,
      imageName: originalImage?.name || ''
    });
    input.value = '';
    counter.textContent = '0/2000';
    setLoading(true);
    const typingNode = appendMessage('assistant', '', { typing: true, hasImage });

    try {
      const formData = new FormData();
      formData.append('message', cleanMessage);
      formData.append('history', JSON.stringify(history.slice(-10)));
      formData.append('store_id', String(activeStoreId));

      if (originalImage) {
        const preparedImage = await prepareImageForUpload(originalImage);
        formData.append('image', preparedImage, preparedImage.name);
      }

      const response = await fetch(config.endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-Token': config.csrfToken
        },
        body: formData
      });

      let data;
      try {
        data = await response.json();
      } catch (_) {
        throw new Error('Server mengembalikan respons yang tidak valid. Periksa log PHP.');
      }

      if (!response.ok || !data.ok) {
        throw new Error(data.error || `Permintaan gagal dengan HTTP ${response.status}.`);
      }

      typingNode.remove();
      appendMessage('assistant', data.answer || 'Tidak ada jawaban.', {
        source: data.source,
        provider: data.provider,
        model: data.model
      });

      const historyMessage = hasImage
        ? `${cleanMessage}\n[Pengguna mengirim satu gambar pada pesan ini.]`
        : cleanMessage;
      history.push({ role: 'user', content: historyMessage });
      history.push({ role: 'assistant', content: data.answer || '' });
      history = history.slice(-10);
      clearSelectedImage();
    } catch (error) {
      typingNode.remove();
      appendMessage('assistant', error.message || 'Terjadi kesalahan saat memproses pertanyaan.', { error: true });
    } finally {
      setLoading(false);
      input.focus();
    }
  };

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    sendMessage(input.value);
  });

  input.addEventListener('input', () => {
    counter.textContent = `${input.value.length}/2000`;
  });

  input.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      form.requestSubmit();
    }
  });

  imageButton?.addEventListener('click', () => imageInput?.click());
  imageInput?.addEventListener('change', () => selectImage(imageInput.files?.[0] || null));
  imageRemove?.addEventListener('click', clearSelectedImage);

  clearButton?.addEventListener('click', () => resetConversation());

  suggestions?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-prompt]');
    if (!button) return;
    input.value = button.dataset.prompt || '';
    counter.textContent = `${input.value.length}/2000`;
    input.focus();
  });

  storeSelect?.addEventListener('change', () => {
    activeStoreId = Number(storeSelect.value || 0);
    const label = storeSelect.options[storeSelect.selectedIndex]?.textContent || 'Toko';
    if (storeName) storeName.textContent = label;
    resetConversation(`Toko aktif diubah menjadi ${label}. Riwayat chat sebelumnya telah dibersihkan agar data antar toko tidak tercampur.`);
  });

  window.addEventListener('beforeunload', () => {
    revokeConversationUrls();
    if (selectedPreviewUrl) URL.revokeObjectURL(selectedPreviewUrl);
  });

  if (imageButton && imageHint && !visionAvailable) {
    imageButton.disabled = true;
    imageHint.textContent = config.providerConfigured
      ? 'Upload gambar nonaktif. Aktifkan AI_VISION_ENABLED=true dan gunakan model vision.'
      : 'Upload gambar memerlukan provider eksternal vision dan API key.';
  }

  if (!config.hasStores) {
    resetConversation('Belum ada toko aktif. Buat toko terlebih dahulu melalui menu Kelola User & Toko.');
    setLoading(false);
    input.disabled = true;
    sendButton.disabled = true;
  } else {
    resetConversation();
    setLoading(false);
    input.focus();
  }
})();
