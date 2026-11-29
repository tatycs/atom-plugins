<?php // Rendered before </footer>; the script below moves the items into the sidebar "Tasks" list, next to Calculate dates ?>
<div id="meta-isad-sync" class="container-xxl mb-3">
  <ul class="list-unstyled mb-0">
    <li>
      <form method="post" class="d-inline" action="<?php echo url_for([$resource, 'module' => 'metaIsadSync', 'action' => 'sync']); ?>">
        <?php echo $form->renderHiddenFields(); ?>
        <?php // Two lines: the label is too long for the sidebar; the second line stays aligned with the text ?>
        <button type="submit" class="btn btn-link atom-icon-link p-0 border-0 text-start d-inline-flex align-items-start"<?php echo null !== $runningJobId ? ' disabled' : ''; ?> title="<?php echo __('Applies the ISAD metadata recorded in Archivematica to this description and the ones below it. A job runs in the background; the report is in Manage jobs.'); ?>">
          <i class="fas fa-fw fa-sync-alt me-1 mt-1" aria-hidden="true"></i><span><?php echo __('Sync ISAD metadata'); ?><br><?php echo __('from Archivematica'); ?></span>
        </button>
      </form>
    </li>
    <?php if (null !== $runningJobId) { ?>
      <li id="meta-isad-sync-running"
        data-status-url="<?php echo url_for(['module' => 'metaIsadSync', 'action' => 'status', 'job' => $runningJobId]); ?>"
        role="status" aria-live="polite">
        <span class="spinner-border spinner-border-sm me-1 text-muted" aria-hidden="true"></span><?php echo __('Syncing…'); ?> <span data-elapsed>0:00</span>
      </li>
    <?php } else { ?>
      <li>
        <i class="fas fa-fw fa-clock me-1 text-muted" aria-hidden="true"></i><?php echo __('Last sync:'); ?> <?php echo $lastSync; ?>
      </li>
    <?php } ?>
  </ul>
</div>

<script <?php echo sfConfig::get('csp_nonce', ''); ?>>
  (function () {
    var box = document.getElementById('meta-isad-sync');
    var calculateDates = document.querySelector('#action-icons a[href$="/calculateDates"]');
    var tasks = calculateDates ? calculateDates.closest('ul') : null;

    // Without AtoM's Tasks list the items stay above the footer
    if (box && tasks) {
      Array.prototype.slice.call(box.querySelectorAll('ul > li')).forEach(function (item) {
        tasks.appendChild(item);
      });
      box.remove();
    }

    // While the job runs: count the time and reload the page when it ends
    var running = document.getElementById('meta-isad-sync-running');

    if (!running || !window.fetch) {
      return;
    }

    var elapsed = running.querySelector('[data-elapsed]');
    var started = Date.now();
    var timer = setInterval(function () {
      var seconds = Math.floor((Date.now() - started) / 1000);
      elapsed.textContent = Math.floor(seconds / 60) + ':' + ('0' + (seconds % 60)).slice(-2);
    }, 1000);

    var poll = function () {
      fetch(running.getAttribute('data-status-url'), { credentials: 'same-origin', cache: 'no-store' })
        .then(function (response) { return response.ok ? response.json() : { status: 'unknown' }; })
        .then(function (data) {
          if ('running' === data.status) {
            setTimeout(poll, 2000);
          } else if ('completed' === data.status || 'error' === data.status) {
            clearInterval(timer);
            window.location.reload();
          } else {
            // Not the job's owner, or the status cannot be read: stop polling
            clearInterval(timer);
          }
        })
        .catch(function () { setTimeout(poll, 5000); });
    };

    setTimeout(poll, 2000);
  })();
</script>
