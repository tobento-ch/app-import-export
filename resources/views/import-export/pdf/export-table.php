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