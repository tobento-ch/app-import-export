<?php
use Tobento\Service\Tag\Attributes;

$form = $view->form();

$modalAttributes = new Attributes([
    'class' => 'modal',
    'data-modal' => [
        'id' => $action->name(),
    ],
]);
$modalAttributes->add('class', $action->getModalPosition());
$modalAttributes->add('class', $action->getModalAnimation());

$modalContentAttributes = new Attributes(['class' => 'modal-content']);
$modalContentAttributes->add('class', $action->getModalSize());

$buttonAttributes = new Attributes([
    'class' => 'button primary',
    'data-bulk-save' => $action->name(),
    'data-bulk-ajax-refresh' => $action->name(),
]);
?>
<div<?= (string)$modalAttributes?>>
    <div class="modal-background"></div>
    <div<?= (string)$modalContentAttributes?>>
        <div class="modal-body" data-bulk-ajax-refresh="<?= $view->esc($action->name()) ?>">
            <?= $form->form([
                'action' => $action->getUrl(),
                'name' => $action->name(),
            ]) ?>
            <?php foreach($action->fields()->column('groupName', 'groupId') as $groupId => $groupName) { ?>
                <section class="fields" data-fields-group="<?= $view->esc($groupId) ?>">
                    <h2 class="group-title"><?= $view->esc($groupName) ?></h2>
                    <?php
                    foreach($action->fields()->group($groupName) as $f) {
                        echo $f->render();
                    }
                    ?>
                </section>
            <?php } ?>
            <?= $form->close() ?>
        </div>
        <div class="modal-foot">
            <div class="buttons spaced">
                <button<?= (string)$buttonAttributes ?>><?= ($step === 1) ? $view->etrans('Next Step') : $view->etrans('Run') ?></button>
                <span class="link modal-close"><?= $view->etrans('Cancel') ?></span>
            </div>
        </div>
    </div>
</div>