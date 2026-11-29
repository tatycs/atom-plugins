<?php decorate_with('layout_2col.php'); ?>

<?php slot('sidebar'); ?>

  <?php echo get_component('settings', 'menu'); ?>
  <?php // The settings menu component sets the page title from the action name ("Index setting"); replace it. ?>
  <?php $sf_response->setTitle(__('ISAD sync settings').' - '.sfConfig::get('app_siteTitle')); ?>

<?php end_slot(); ?>

<?php slot('title'); ?>

  <h1><?php echo __('ISAD sync settings'); ?></h1>

<?php end_slot(); ?>

<?php slot('content'); ?>

  <?php if (0 < count($missingTables)) { ?>
    <div class="alert alert-danger" role="alert">
      <?php echo __('The plugin tables are missing. Ask a system administrator to run: %1%', [
          '%1%' => '<code>php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install</code>',
      ]); ?>
    </div>
  <?php } ?>

  <div class="alert <?php echo ('' !== $storageService['url'] && $storageService['apiKeySet']) ? 'alert-info' : 'alert-warning'; ?>" role="alert">
    <?php if ('' !== $storageService['url'] && $storageService['apiKeySet']) { ?>
      <?php echo __('Storage Service connection: %1% (user "%2%").', [
          '%1%' => $storageService['url'],
          '%2%' => $storageService['username'],
      ]); ?>
    <?php } else { ?>
      <?php echo __('The Storage Service connection is not configured. The Sync reads the AIP METS through it.'); ?>
    <?php } ?>
    <?php if ($sf_context->getConfiguration()->isPluginEnabled('arStorageServicePlugin')) { ?>
      <?php echo link_to(__('Storage Service settings'), ['module' => 'arStorageServiceSettings', 'action' => 'settings']); ?>
    <?php } ?>
  </div>

  <?php echo $form->renderGlobalErrors(); ?>

  <?php echo $form->renderFormTag(url_for(['module' => 'metaIsadSyncSettings', 'action' => 'index'])); ?>

    <?php echo $form->renderHiddenFields(); ?>

    <div class="accordion mb-3">
      <div class="accordion-item">
        <h2 class="accordion-header" id="conflict-rules-heading">
          <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#conflict-rules-collapse" aria-expanded="true" aria-controls="conflict-rules-collapse">
            <?php echo __('Conflict rules'); ?>
          </button>
        </h2>
        <div id="conflict-rules-collapse" class="accordion-collapse collapse show" aria-labelledby="conflict-rules-heading">
          <div class="accordion-body">
            <p><?php echo __('Applied to every Sync (button, command line and cron). Equal values are never changed.'); ?></p>

            <?php echo render_field($form->meta_isad_sync_on_different->label(__('Values differ'))); ?>

            <?php echo render_field($form->meta_isad_sync_on_empty_in_atom->label(__('Empty in AtoM, filled in Archivematica'))); ?>

            <?php echo render_field($form->meta_isad_sync_on_emptied_in_mets->label(__('Filled in AtoM, emptied in Archivematica'))); ?>
          </div>
        </div>
      </div>
      <div class="accordion-item">
        <h2 class="accordion-header" id="permissions-heading">
          <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#permissions-collapse" aria-expanded="true" aria-controls="permissions-collapse">
            <?php echo __('Permissions'); ?>
          </button>
        </h2>
        <div id="permissions-collapse" class="accordion-collapse collapse show" aria-labelledby="permissions-heading">
          <div class="accordion-body">
            <p><?php echo __('Administrators can always do both. Running the plugin also needs AtoM permission to edit the description, and adding pending terms needs AtoM permission to create terms or authority records.'); ?></p>

            <?php echo render_field($form->meta_isad_sync_groups_manage->label(__('Groups that can change these settings'))); ?>

            <?php echo render_field($form->meta_isad_sync_groups_run->label(__('Groups that can run the plugin (Sync button, pending terms)'))->help(__('"authenticated" means every logged-in user.'))); ?>
          </div>
        </div>
      </div>
    </div>

    <section class="actions mb-3">
      <input class="btn atom-btn-outline-success" type="submit" value="<?php echo __('Save'); ?>">
    </section>

  </form>

  <h2 class="h5 mt-4"><?php echo __('Term mappings'); ?></h2>
  <?php if (0 === count($mappings)) { ?>
    <p><?php echo __('No term mappings.'); ?></p>
  <?php } else { ?>
    <div class="table-responsive mb-3">
      <table class="table table-bordered mb-0">
        <thead>
          <tr>
            <th><?php echo __('Value'); ?></th>
            <th><?php echo __('Vocabulary'); ?></th>
            <th><?php echo __('AtoM term'); ?></th>
            <th><?php echo __('Actions'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($mappings as $mapping) { ?>
            <tr>
              <td><?php echo $mapping['value']; ?></td>
              <td><?php echo $mapping['vocabulary']; ?></td>
              <td><?php echo $mapping['target']; ?></td>
              <td>
                <form method="post" action="<?php echo url_for(['module' => 'metaIsadSyncSettings', 'action' => 'deleteMapping']); ?>">
                  <?php echo $listForm->renderHiddenFields(); ?>
                  <input type="hidden" name="id" value="<?php echo $mapping['id']; ?>">
                  <button type="submit" class="btn btn-sm atom-btn-outline-danger"><?php echo __('Remove'); ?></button>
                </form>
              </td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  <?php } ?>

  <h2 class="h5 mt-4"><?php echo __('Ignored terms'); ?></h2>
  <?php if (0 === count($ignoredTerms)) { ?>
    <p><?php echo __('No ignored terms.'); ?></p>
  <?php } else { ?>
    <div class="table-responsive mb-3">
      <table class="table table-bordered mb-0">
        <thead>
          <tr>
            <th><?php echo __('Value'); ?></th>
            <th><?php echo __('Vocabulary'); ?></th>
            <th><?php echo __('Actions'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($ignoredTerms as $ignored) { ?>
            <tr>
              <td><?php echo $ignored['value']; ?></td>
              <td><?php echo $ignored['vocabulary']; ?></td>
              <td>
                <form method="post" action="<?php echo url_for(['module' => 'metaIsadSyncSettings', 'action' => 'unignore']); ?>">
                  <?php echo $listForm->renderHiddenFields(); ?>
                  <input type="hidden" name="id" value="<?php echo $ignored['id']; ?>">
                  <button type="submit" class="btn btn-sm atom-btn-white"><?php echo __('Stop ignoring'); ?></button>
                </form>
              </td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  <?php } ?>

  <p><?php echo link_to(__('Pending terms'), ['module' => 'metaIsadSyncPendingTerms', 'action' => 'index']); ?></p>

<?php end_slot(); ?>
