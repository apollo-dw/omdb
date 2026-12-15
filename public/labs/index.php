<?php
    $PageTitle = "Labs";
    require '../header.php';

    $labsPages = [
        [
            'title' => 'Recommendations',
            'url' => '/labs/recommendations.php',
            'description' => 'Play with the weights and settings of the recommendation system!',
        ],
        [
            'title' => 'Usermap',
            'url' => '/labs/usermap.php',
            'description' => 'Shows an embedding map of users on OMDB',
        ],
        [
            'title' => 'Stats',
            'url' => '/labs/stats.php',
            'description' => 'See some random OMDB stats!',
        ],
        [
            'title' => 'Tournament spreadsheet formatter',
            'url' => '/labs/format-tournament-spreadsheets.php',
            'description' => 'Format spreadsheet cells into a pastable format for tournament editing on OMDB',
        ],
        [
            'title' => 'Mapset Chart',
            'url' => '/labs/mapset-chart.php',
            'description' => 'See the top 50 mapsets',
        ],
        [
            'title' => 'Orphaned Tournament Customs',
            'url' => '/labs/orphaned-tournament-customs.php',
            'description' => 'Maps with the tournament custom descriptor that dont have their tournament in OMDB',
        ],
    ];
?>

<h1>Labs</h1>
<span class="subText">Try Out Some Epic New Stuffz Here!!!!1</span>

<hr>

<div class="flex-row-container" style="gap:0.75em;">
    <?php foreach ($labsPages as $labPage) { ?>
        <div class="flex-child" style="padding:1em;box-sizing:border-box;background-color: var(--main-theme-color);">
            <h3 style="margin-top:0;margin-bottom:0.25em;"><a href="<?php echo safe_htmlspecialchars($labPage['url'], ENT_QUOTES); ?>"><?php echo safe_htmlspecialchars($labPage['title'], ENT_QUOTES); ?></a></h3>
            <div class="subText"><?php echo safe_htmlspecialchars($labPage['description'], ENT_QUOTES); ?></div>
        </div>
    <?php } ?>
</div>

<?php
require '../footer.php';
?>
