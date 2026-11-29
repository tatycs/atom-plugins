<?php // Rendered before </footer>; the script below moves the items into the sidebar "Tasks" list, next to Calculate dates ?>
<div id="meta-isad-sync" class="container-xxl mb-3">
  <ul class="list-unstyled mb-0">
    <li>
      <form method="post" class="d-inline" action="<?php echo url_for([$resource, 'module' => 'metaIsadSync', 'action' => 'sync']); ?>">
        <?php echo $form->renderHiddenFields(); ?>
        <?php // Two lines: the label is too long for the sidebar; the second line stays aligned with the text ?>
        <button type="submit" class="btn btn-link atom-icon-link p-0 border-0 text-start d-inline-flex align-items-start" title="<?php echo __('Applies the ISAD metadata recorded in Archivematica to every description of this AIP. A job runs in the background; the report is in Manage jobs.'); ?>">
          <i class="fas fa-fw fa-sync-alt me-1 mt-1" aria-hidden="true"></i><span><?php echo __('Sync ISAD metadata'); ?><br><?php echo __('from Archivematica'); ?></span>
        </button>
      </form>
    </li>
    <li>
      <i class="fas fa-fw fa-clock me-1 text-muted" aria-hidden="true"></i><?php echo __('Last sync:'); ?> <?php echo $lastSync; ?>
    </li>
  </ul>
</div>

<script <?php echo sfConfig::get('csp_nonce', ''); ?>>
  (function () {
    var box = document.getElementById('meta-isad-sync');
    var calculateDates = document.querySelector('#action-icons a[href$="/calculateDates"]');
    var tasks = calculateDates ? calculateDates.closest('ul') : null;

    // Without AtoM's Tasks list the items stay above the footer
    if (!box || !tasks) {
      return;
    }

    Array.prototype.slice.call(box.querySelectorAll('ul > li')).forEach(function (item) {
      tasks.appendChild(item);
    });
    box.remove();
  })();
</script>
