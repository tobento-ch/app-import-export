<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <title><?= $view->esc($title ?? 'Export') ?></title>

        <?php
        // Render linked CSS only when inline styles are disabled:
        if (!$withInlineCssStyles) {
            echo $view->assets()->render();
        }
        ?>
        
        <?php
        // Assets can be included in every subview too.
        $view->asset('assets/css/basis.css');
        $view->asset('assets/css/app.css');
        ?>
    </head>
    <body class="content">
        <?php if (!empty($showTitle) && !empty($title)) { ?>
            <h1><?= $view->esc($title) ?></h1>
        <?php } ?>
        
        <?php if (!empty($description)) { ?>
            <p><?= $view->esc($description) ?></p>
        <?php } ?>

        <?php if (!empty($rows)) { ?>
            <?php foreach ($rows as $row) { ?>
                <div class="my-m px-s pb-s background-gray-100">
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