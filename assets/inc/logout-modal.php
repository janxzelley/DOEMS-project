<div class="confirm-modal-overlay" id="logoutModalOverlay">
  <div class="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
    <div class="confirm-modal-body">
      <div class="confirm-modal-icon">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 9V5.25A2.25 2.25 0 0 1 10.5 3h6a2.25 2.25 0 0 1 2.25 2.25v13.5A2.25 2.25 0 0 1 16.5 21h-6a2.25 2.25 0 0 1-2.25-2.25V15M12 9l-3 3m0 0 3 3m-3-3H21" />
        </svg>
      </div>
      <div>
        <h3 class="confirm-modal-title" id="logoutModalTitle">Log out</h3>
        <p class="confirm-modal-text">Are you sure you want to log out? You'll need to sign in again to access your account.</p>
      </div>
    </div>
    <div class="confirm-modal-actions">
      <button type="button" class="confirm-modal-btn cancel" id="logoutModalCancel">Cancel</button>
      <button type="button" class="confirm-modal-btn confirm" id="logoutModalConfirm">Log out</button>
    </div>
  </div>
</div>

<script>
(function () {
  var overlay = document.getElementById('logoutModalOverlay');
  var confirmBtn = document.getElementById('logoutModalConfirm');
  var cancelBtn = document.getElementById('logoutModalCancel');
  var pendingHref = null;

  function openLogoutModal(href) {
    pendingHref = href;
    overlay.classList.add('show');
  }
  function closeLogoutModal() {
    overlay.classList.remove('show');
    pendingHref = null;
  }

  cancelBtn.addEventListener('click', closeLogoutModal);
  overlay.addEventListener('click', function (e) {
    if (e.target === overlay) closeLogoutModal();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && overlay.classList.contains('show')) closeLogoutModal();
  });
  confirmBtn.addEventListener('click', function () {
    if (pendingHref) window.location.href = pendingHref;
  });

  document.querySelectorAll('#logoutBtn, #logoutBtn2').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      openLogoutModal(this.getAttribute('href'));
    });
  });
})();
</script>
