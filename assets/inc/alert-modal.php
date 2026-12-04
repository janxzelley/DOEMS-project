<?php
$__rawAlertType = $alertType ?? 'error';
$alertType = in_array($__rawAlertType, ['success', 'error', 'warning', 'info'], true) ? $__rawAlertType : 'error';
unset($__rawAlertType);
$__blocking = in_array($alertType, ['error', 'warning'], true);
$__notice = [
    'type'  => $alertType,
    'title' => (string)($alertTitle ?? ($alertType === 'success' ? 'Success' : 'Something went wrong')),
    'text'  => (string)($alertText ?? ''),
];
?>
<script>
(function () {
  var n = <?= json_encode($__notice, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var blocking = <?= $__blocking ? 'true' : 'false' ?>;
  function show() { if (window.SitePopup) { if (blocking) SitePopup.alert(n); else SitePopup.toast(n); } }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', show); else show();
})();
</script>
<?php unset($alertType, $alertTitle, $alertText, $__blocking, $__notice); ?>
