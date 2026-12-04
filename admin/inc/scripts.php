<script src="../assets/js/site-popup.js?v=2"></script>
<script src="../assets/js/sidebar.js?v=1" defer></script>
<?php include __DIR__ . '/../../assets/inc/logout-modal.php'; ?>
<script>
    var userMenuBtn = document.getElementById('userMenuBtn');
    if (userMenuBtn) {
        userMenuBtn.addEventListener('click', function (e) {
            if (e.target.closest('.user-dropdown')) return;
            var bellBtn = document.getElementById('bellBtn');
            if (bellBtn) bellBtn.classList.remove('open');
            this.classList.toggle('open');
        });
    }

    var bellBtn = document.getElementById('bellBtn');
    if (bellBtn) {
        bellBtn.addEventListener('click', function (e) {
            if (e.target.closest('.notif-dropdown')) return;
            if (window.matchMedia('(max-width: 900px)').matches) {
                this.classList.add('read');
                doemsMarkNotificationsRead();
                window.location.href = 'notifications.php';
                return;
            }
            if (userMenuBtn) userMenuBtn.classList.remove('open');
            this.classList.toggle('open');
            if (this.classList.contains('open')) {
                this.classList.add('read');
                doemsMarkNotificationsRead();
            }
        });
    }

    function doemsMarkNotificationsRead() {
        fetch('mark-notifications-read.php', { method: 'POST' }).catch(function () {});
    }

    document.addEventListener('click', function (e) {
        if (userMenuBtn && !userMenuBtn.contains(e.target)) userMenuBtn.classList.remove('open');
        if (bellBtn && !bellBtn.contains(e.target)) bellBtn.classList.remove('open');
    });

    (function () {
        var toggleBtn = document.getElementById('sidebarToggleBtn');
        var sidebar = document.querySelector('.dash-sidebar');
        if (!toggleBtn || !sidebar) return;

        var backdrop = document.createElement('div');
        backdrop.className = 'sidebar-backdrop';
        document.body.appendChild(backdrop);

        function closeSidebar() {
            sidebar.classList.remove('open');
            backdrop.classList.remove('open');
        }

        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('open');
            backdrop.classList.toggle('open');
        });
        backdrop.addEventListener('click', closeSidebar);
        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', closeSidebar);
        });
    })();

    (function () {
        document.querySelectorAll('.pw-toggle-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var row = document.getElementById(btn.getAttribute('data-target'));
                if (!row) return;
                var opening = row.style.display === 'none';
                document.querySelectorAll('.pw-row').forEach(function (r) { r.style.display = 'none'; });
                if (opening) {
                    row.style.display = '';
                    var firstInput = row.querySelector('input[name="new_password"]');
                    if (firstInput) firstInput.focus();
                }
            });
        });
        document.querySelectorAll('.pw-cancel-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var row = document.getElementById(btn.getAttribute('data-target'));
                if (row) row.style.display = 'none';
            });
        });
    })();

    document.querySelectorAll('.confirm-delete-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var theForm = this;
            SitePopup.confirm({
                title: theForm.dataset.title || 'Are you sure?',
                text: theForm.dataset.text || 'This action cannot be undone.',
                icon: 'warning',
                confirmText: theForm.dataset.confirm || 'Delete',
                cancelText: 'Cancel',
                danger: true
            }).then(function (confirmed) {
                if (confirmed) { doemsSetButtonLoading(theForm); theForm.submit(); }
            });
        });
    });

    document.querySelectorAll('.confirm-action-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var theForm = this;
            SitePopup.confirm({
                title: theForm.dataset.title || 'Confirm this action?',
                text: theForm.dataset.text || '',
                icon: theForm.dataset.icon || 'question',
                confirmText: theForm.dataset.confirm || 'Yes, continue',
                cancelText: 'Cancel',
                danger: true
            }).then(function (confirmed) {
                if (confirmed) { doemsSetButtonLoading(theForm); theForm.submit(); }
            });
        });
    });
</script>

<?php if (!empty($notice) && is_array($notice)):
    $__noticeType = in_array($notice['type'] ?? '', ['success', 'error', 'warning', 'info'], true) ? $notice['type'] : 'success';
    $__noticeTitle = $__noticeType === 'success' ? 'Success' : ($__noticeType === 'warning' ? 'Please check' : 'Something went wrong');
?>
<script>
    SitePopup.toast({
        type: <?= json_encode($__noticeType) ?>,
        title: <?= json_encode($__noticeTitle) ?>,
        text: <?= json_encode($notice['text']) ?>
    });
</script>
<?php endif; ?>
