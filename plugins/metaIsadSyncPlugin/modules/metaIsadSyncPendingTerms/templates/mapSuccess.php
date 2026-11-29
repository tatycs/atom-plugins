<?php decorate_with('layout_1col.php'); ?>

<?php $sf_response->setTitle(__('Use existing term for "%1%"', ['%1%' => $pending['value']]).' - '.sfConfig::get('app_siteTitle')); ?>

<?php slot('title'); ?>

  <h1><?php echo __('Use existing term for "%1%"', ['%1%' => $pending['value']]); ?></h1>

<?php end_slot(); ?>

<?php slot('content'); ?>

  <p><?php echo __('Vocabulary: %1%. The link is remembered and applied by later syncs.', ['%1%' => $vocabularyLabel]); ?></p>

  <form method="get" action="<?php echo url_for(['module' => 'metaIsadSyncPendingTerms', 'action' => 'map']); ?>" class="mb-3">
    <input type="hidden" name="id" value="<?php echo $pending['id']; ?>">
    <div class="input-group">
      <input type="text" name="q" class="form-control" value="<?php echo $query; ?>" placeholder="<?php echo __('Search'); ?>" aria-label="<?php echo __('Search'); ?>">
      <button type="submit" class="btn atom-btn-white"><?php echo __('Search'); ?></button>
    </div>
  </form>

  <?php if (0 === count($candidates)) { ?>
    <div class="alert alert-info" role="alert">
      <?php echo __('No matching terms. Try another search.'); ?>
    </div>
  <?php } else { ?>
    <form method="post" action="<?php echo url_for(['module' => 'metaIsadSyncPendingTerms', 'action' => 'map', 'id' => $pending['id']]); ?>">
      <?php echo $form->renderHiddenFields(); ?>
      <div class="list-group mb-3">
        <?php foreach ($candidates as $i => $candidate) { ?>
          <label class="list-group-item">
            <input class="form-check-input me-2" type="radio" name="target" value="<?php echo $candidate['id']; ?>"<?php echo 0 === $i ? ' checked' : ''; ?>>
            <?php echo $candidate['name']; ?>
          </label>
        <?php } ?>
      </div>
      <section class="actions mb-3">
        <button type="submit" class="btn atom-btn-outline-success"><?php echo __('Use this term'); ?></button>
        <?php echo link_to(__('Cancel'), ['module' => 'metaIsadSyncPendingTerms', 'action' => 'index'], ['class' => 'btn atom-btn-outline-light']); ?>
      </section>
    </form>
  <?php } ?>

<?php end_slot(); ?>
