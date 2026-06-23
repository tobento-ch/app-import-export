<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <title><?= $view->esc($title ?? 'Export') ?></title>

        <?= $view->assets()->render() ?>

        <?php
        // Assets can be included in every subview too.
        $view->asset('assets/css/basis.css');
        $view->asset('assets/css/app.css');
        ?>
    </head>
    <body class="m-m content">
        <?php if (!empty($showTitle) && !empty($title)) { ?>
            <h1 class="max-width-l"><?= $view->esc($title) ?></h1>
        <?php } ?>
        
        <?php if (!empty($description)) { ?>
            <p class="max-width-l"><?= $view->esc($description) ?></p>
        <?php } ?>

        <?php if (!empty($rows)) { ?>
            <?php foreach ($rows as $row) { ?>
                <div class="py-m max-width-l overflow-wrap-anywhere lined">
                    <?php foreach ($row->all() as $name => $value) { ?>
                        <div class="mt-s mb-xxs"><?= $view->esc($name) ?></div>
                        <div class="text-700"><?= $view->esc($ensureString($value)) ?></div>
                    <?php } ?>
                </div>
            <?php } ?>
        <?php } else { ?>
            <p><?= $view->etrans('No data available.') ?></p>
        <?php } ?>
    </body>
</html>