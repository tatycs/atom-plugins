<?php decorate_with('layout_1col.php'); ?>

<?php slot('title'); ?>

  <h1><?php echo __('Pending terms'); ?></h1>

<?php end_slot(); ?>

<?php slot('content'); ?>

  <?php if (0 === count($pendingTerms)) { ?>
    <div class="alert alert-info" role="alert">
      <?php echo __('There are no pending terms.'); ?>
    </div>
  <?php } ?>

<?php end_slot(); ?>
