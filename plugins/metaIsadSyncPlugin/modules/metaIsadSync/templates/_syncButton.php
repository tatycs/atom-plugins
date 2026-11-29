<div id="meta-isad-sync" class="container-xxl mb-3">
  <form method="post" action="<?php echo url_for([$resource, 'module' => 'metaIsadSync', 'action' => 'sync']); ?>">
    <?php echo $form->renderHiddenFields(); ?>
    <button type="submit" class="btn atom-btn-outline-light">
      <?php echo __('Sync ISAD metadata from Archivematica'); ?>
    </button>
  </form>
</div>

<?php // Move the button next to the description actions (Edit, Delete, ...) when they are on the page ?>
<script <?php echo sfConfig::get('csp_nonce', ''); ?>>
  (function () {
    var box = document.getElementById('meta-isad-sync');
    var actions = document.querySelector('#main-column ul.actions');

    if (!box || !actions) {
      return;
    }

    var item = document.createElement('li');
    var form = box.querySelector('form');
    form.classList.add('d-inline');
    item.appendChild(form);
    actions.appendChild(item);
    box.remove();
  })();
</script>
