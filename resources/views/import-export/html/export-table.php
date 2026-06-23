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
            <table>
                <thead>
                    <tr>
                        <?php foreach (array_keys($rows[0]->all()) as $col) { ?>
                            <th><?= $view->esc($col) ?></th>
                        <?php } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) { ?>
                        <tr>
                            <?php foreach ($row->all() as $value) { ?>
                                <td><?= $view->esc($ensureString($value)) ?></td>
                            <?php } ?>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } else { ?>
            <p><?= $view->etrans('No data available.') ?></p>
        <?php } ?>

    </body>
</html>