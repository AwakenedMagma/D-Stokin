<?php
require_once __DIR__ . '/../app/config/koneksi.php';
require_once __DIR__ . '/../app/services/ai_provider.php';
require_once __DIR__ . '/../app/services/ai_upload.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['login'])) { header('Location: login.php'); exit; }
hydrateSessionUser($conn);
requireAiAssistantAccess();

if (empty($_SESSION['ai_csrf'])) {
    $_SESSION['ai_csrf'] = bin2hex(random_bytes(32));
}

$stores = isSuperAdmin() ? getAllStores($conn) : [];
$selectedStoreId = isSuperAdmin() ? (int)($stores[0]['id'] ?? 0) : (int)(currentStoreId() ?? 0);
$selectedStoreName = isSuperAdmin() ? (string)($stores[0]['nama_toko'] ?? 'Belum ada toko') : currentStoreName();
$providerConfig = aiProviderConfig();
$providerInfo = aiProviderPublicInfo($providerConfig);
$imageConfig = aiImageUploadConfig($providerConfig);

include __DIR__ . '/../app/includes/header.php';
?>
<div class="topbar">
  <div>💬 AI Assistant</div>
  <div class="subtitle">Stok Terkendali, Masa Depan Terprediksi. D-stokin AI siap membantu kelola gudangmu.</div>
</div>

<div class="content ai-page">
  <?php if (isSuperAdmin()): ?>
    <div class="card ai-store-selector-card">
      <div>
        <strong>Toko yang dianalisis</strong>
        <p>Platform Admin harus memilih satu toko. Data antar toko tidak dicampur dalam satu percakapan.</p>
      </div>
      <select id="aiStoreSelect" class="ai-store-select" <?= empty($stores) ? 'disabled' : '' ?>>
        <?php foreach ($stores as $store): ?>
          <option value="<?= (int)$store['id'] ?>"><?= htmlspecialchars($store['nama_toko']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>

  <div class="ai-layout">
    <aside class="card ai-info-panel">
      <div class="ai-orb">AI</div>
      <h3>D-Stokin Assistant</h3>
      <p>Gunakan assistant untuk membaca kondisi stok, menentukan prioritas restock, menilai pergerakan barang, dan menyusun tindakan operasional UMKM.</p>


      <div class="ai-scope-box">
        <strong>Ruang lingkup</strong>
        <span>Stok dan inventaris</span>
        <span>Barang masuk dan keluar</span>
        <span>Restock dan tren permintaan</span>
        <span>Promosi dan operasional UMKM</span>
        <span>HPP, margin, BEP, dan safety stock</span>
      </div>

      <div class="ai-guardrail-note">
        Assistant menolak pertanyaan di luar konteks bisnis serta konten ilegal, pornografi, peretasan, penipuan, dan tindakan berbahaya. API key tidak dikirim ke browser.
      </div>
    </aside>

    <section class="card ai-chat-card">
      <div class="ai-chat-header">
        <div>
          <strong id="aiChatStoreName"><?= htmlspecialchars($selectedStoreName) ?></strong>
          <span>Data dibaca langsung dari inventaris.</span>
        </div>
        <button type="button" class="btn btn-secondary" id="aiClearButton">Bersihkan chat</button>
      </div>

      <div class="ai-suggestions" id="aiSuggestions">
        <button type="button" data-prompt="Ringkas kondisi stok toko saya.">Ringkasan stok</button>
        <button type="button" data-prompt="Apa saja stok rendah yang harus saya perhatikan hari ini?">Stok rendah</button>
        <button type="button" data-prompt="Barang apa yang habis?">Barang habis</button>
        <button type="button" data-prompt="Barang apa yang paling perlu direstock dan mengapa?">Prioritas restock</button>
        <button type="button" data-prompt="Analisis barang yang paling cepat bergerak dalam 30 hari terakhir.">Barang cepat bergerak</button>
      </div>

      <div class="ai-messages" id="aiMessages" aria-live="polite"></div>

      <form class="ai-compose" id="aiForm" enctype="multipart/form-data">
        <label for="aiMessage" class="sr-only">Pertanyaan untuk AI Assistant</label>
        <textarea id="aiMessage" maxlength="2000" rows="2" placeholder="Contoh: Berapa stok barang yang saya punya sekarang ?"></textarea>

        <div class="ai-image-preview" id="aiImagePreview" hidden>
          <img id="aiImagePreviewImg" alt="Pratinjau gambar yang akan dianalisis">
          <div class="ai-image-preview-info">
            <strong id="aiImageName">Gambar</strong>
            <span id="aiImageMeta"></span>
          </div>
          <button type="button" class="ai-image-remove" id="aiImageRemove" aria-label="Hapus gambar">×</button>
        </div>

        <div class="ai-compose-actions">
          <div class="ai-compose-left">
            <input
              type="file"
              id="aiImageInput"
              accept="image/jpeg,image/png,image/webp"
              hidden
            >
            <button type="button" class="btn btn-secondary ai-image-button" id="aiImageButton">
              📎 Tambah gambar
            </button>
            <span id="aiCharCounter">0/2000</span>
          </div>
          <button type="submit" class="btn btn-primary" id="aiSendButton">Kirim pertanyaan</button>
        </div>
        <p class="ai-image-hint" id="aiImageHint">
          JPG, PNG, atau WebP. Maksimal <?= htmlspecialchars((string)$imageConfig['max_mb']) ?> MB. Gambar tidak disimpan permanen.
        </p>
      </form>
    </section>
  </div>
</div>

<script>
window.aiAssistantConfig = <?= json_encode([
    'endpoint' => 'api/ai_assistant.php',
    'csrfToken' => $_SESSION['ai_csrf'],
    'isSuperAdmin' => isSuperAdmin(),
    'storeId' => $selectedStoreId,
    'storeName' => $selectedStoreName,
    'hasStores' => !isSuperAdmin() || !empty($stores),
    'provider' => $providerInfo['provider'],
    'providerModel' => $providerInfo['model'],
    'providerConfigured' => $providerInfo['configured'],
    'localOnly' => $providerInfo['local_only'],
    'visionEnabled' => $providerInfo['vision_enabled'],
    'visionMaxBytes' => $imageConfig['max_bytes'],
    'visionMaxMb' => $imageConfig['max_mb'],
    'visionAllowedTypes' => $imageConfig['allowed_types'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="assets/js/ai_assistant.js"></script>
<?php include __DIR__ . '/../app/includes/footer.php'; ?>
