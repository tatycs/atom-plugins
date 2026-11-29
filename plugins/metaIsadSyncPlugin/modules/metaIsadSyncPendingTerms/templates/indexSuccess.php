<?php decorate_with('layout_1col.php'); ?>

<?php $sf_response->setTitle(__('Pending terms').' - '.sfConfig::get('app_siteTitle')); ?>

<?php slot('title'); ?>

  <h1><?php echo __('Pending terms'); ?></h1>

<?php end_slot(); ?>

<?php slot('content'); ?>

  <?php if (0 < count($missingTables)) { ?>
    <div class="alert alert-danger" role="alert">
      <?php echo __('The plugin tables are missing. Ask a system administrator to run: %1%', [
          '%1%' => '<code>php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install</code>',
      ]); ?>
    </div>
  <?php } elseif (0 === count($pendingTerms)) { ?>
    <div class="alert alert-info" role="alert">
      <?php echo __('There are no pending terms.'); ?>
    </div>
  <?php } else { ?>

    <p><?php echo __('Values from Archivematica that were not found in AtoM. They are not applied until they are added, linked to an existing term or ignored.'); ?></p>

    <div class="table-responsive mb-3">
      <table class="table table-bordered mb-0">
        <thead>
          <tr>
            <th><?php echo __('Value'); ?></th>
            <th><?php echo __('Vocabulary'); ?></th>
            <th><?php echo __('Descriptions'); ?></th>
            <th><?php echo __('Actions'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pendingTerms as $term) { ?>
            <tr>
              <td><?php echo $term['value']; ?></td>
              <td><?php echo $term['vocabulary']; ?></td>
              <td>
                <?php foreach ($term['descriptions'] as $description) { ?>
                  <?php echo link_to(render_title($description), [$description, 'module' => 'informationobject']); ?><br>
                <?php } ?>
                <?php if ($term['count'] > count($term['descriptions'])) { ?>
                  <?php echo __('and %1% more', ['%1%' => $term['count'] - count($term['descriptions'])]); ?>
                <?php } ?>
              </td>
              <td>
                <div class="d-flex flex-wrap gap-2">
                  <?php if ($term['canCreate']) { ?>
                    <form method="post" action="<?php echo url_for(['module' => 'metaIsadSyncPendingTerms', 'action' => 'addTerm']); ?>">
                      <?php echo $form->renderHiddenFields(); ?>
                      <input type="hidden" name="id" value="<?php echo $term['id']; ?>">
                      <button type="submit" class="btn btn-sm atom-btn-white"><?php echo __('Add'); ?></button>
                    </form>
                  <?php } ?>
                  <?php echo link_to(__('Use existing term'), ['module' => 'metaIsadSyncPendingTerms', 'action' => 'map', 'id' => $term['id']], ['class' => 'btn btn-sm atom-btn-white']); ?>
                  <form method="post" action="<?php echo url_for(['module' => 'metaIsadSyncPendingTerms', 'action' => 'ignore']); ?>">
                    <?php echo $form->renderHiddenFields(); ?>
                    <input type="hidden" name="id" value="<?php echo $term['id']; ?>">
                    <button type="submit" class="btn btn-sm atom-btn-white"><?php echo __('Ignore'); ?></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>

    <section class="actions mb-3 d-flex flex-wrap gap-2">
      <?php if ($canCreateAny) { ?>
        <form method="post" action="<?php echo url_for(['module' => 'metaIsadSyncPendingTerms', 'action' => 'addTerm']); ?>">
          <?php echo $form->renderHiddenFields(); ?>
          <input type="hidden" name="all" value="1">
          <button type="submit" class="btn atom-btn-outline-light"><?php echo __('Add all'); ?></button>
        </form>
      <?php } ?>
      <form method="post" action="<?php echo url_for(['module' => 'metaIsadSyncPendingTerms', 'action' => 'syncAffected']); ?>">
        <?php echo $form->renderHiddenFields(); ?>
        <button type="submit" class="btn atom-btn-outline-light"><?php echo __('Sync affected descriptions'); ?></button>
      </form>
    </section>

  <?php } ?>

  <?php if ($canManage) { ?>
    <p><?php echo link_to(__('ISAD sync settings'), ['module' => 'metaIsadSyncSettings', 'action' => 'index']); ?></p>
  <?php } ?>

<?php end_slot(); ?>
