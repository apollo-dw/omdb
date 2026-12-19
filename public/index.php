<?php
    $PageTitle = "Home";
    require_once __DIR__ . '/../app/base.php';
    require 'header.php';
?>

<div style="display: flex;">
    <div>
        welcome to OMDB - a place to rate maps! discover new maps, check out people's ratings, AND STUFF. <br>
        <span style="color:grey;">
            <?php
            $motd = getMapOfTheDay($conn, $mode);

            $query = "SELECT
                    COUNT(*) AS total_users,
                    SUM(CASE WHEN `LastAccessedSite` >= NOW() - INTERVAL 24 HOUR THEN 1 ELSE 0 END) AS online_users,
                    (SELECT COUNT(DISTINCT UserID) FROM ratings WHERE `date` >= NOW() - INTERVAL 24 HOUR) AS active_raters,
                    (SELECT COUNT(*) FROM `ratings`) AS total_ratings,
                    (SELECT COUNT(*) FROM ratings WHERE `date` >= NOW() - INTERVAL 24 HOUR) AS ratings_today,
                    (SELECT COUNT(*) FROM `comments`) AS total_comments,
                    (SELECT COUNT(*) FROM `comments` WHERE `date` >= NOW() - INTERVAL 24 HOUR) AS comments_today,
                    (SELECT COUNT(*) FROM `reviews`) AS total_reviews,
                    (SELECT COUNT(*) FROM `lists`) AS total_lists
                FROM `users`
            ";

            $stmt = $conn->prepare($query);
            $stmt->execute();
            $result = $stmt->get_result();
            $stats = $result->fetch_assoc();
            $stmt->close();
            ?>

            <span title='<?php echo (int)$stats["online_users"]; ?> within the last day, <?php echo (int)$stats["active_raters"]; ?> rated maps within the last day' style='border-bottom:1px dotted var(--main-theme-text-color);'><?php echo (int)$stats["total_users"]; ?> users</span>,
            <span title='<?php echo (int)$stats["ratings_today"]; ?> within the last day' style='border-bottom:1px dotted var(--main-theme-text-color);'><?php echo (int)$stats["total_ratings"]; ?> ratings</span>,
            <span title='<?php echo (int)$stats["comments_today"]; ?> within the last day' style='border-bottom:1px dotted var(--main-theme-text-color);'><?php echo (int)$stats["total_comments"]; ?> comments</span>, <?php echo (int)$stats["total_reviews"]; ?> reviews, <?php echo (int)$stats["total_lists"]; ?> lists
        </span>
    </div>
</div>
<hr>
<div class="flex-container column-when-mobile-container">
	<div class="flex-child column-when-mobile scroll-panel" style="width:40%;">
		<?php RenderFrontPageRatings($conn, $userId, $mode, $motd); ?>
	</div>
    <div class="flex-child column-when-mobile scroll-panel" style="width:60%;">
        <?php RenderFrontPageComments($conn, $userId, $mode); ?>
    </div>
</div>

<br>

<div class="feature-strip column-when-mobile-container">
    <?php RenderLatestNewsWidget($conn); ?>
    <div class="feature-strip-main column-when-mobile">
       <?php RenderFrontPageRecentlyRankedSets($conn, $mode); ?>
    </div>
</div>

<br>

<div class="flex-container column-when-mobile-container">
    <div class="flex-child column-when-mobile home-panel" style="width:33%;">
        <?php RenderFrontPageMOTD($conn, $motd); ?>
    </div>

    <div class="flex-child column-when-mobile" style="width:33%;">
        <?php RenderFrontPageHighestChartingMap($conn, $mode); ?>
    </div>
    <div class="flex-child column-when-mobile home-panel" style="width:34%;">
        <?php RenderFrontPageMostRatedSets($conn, $mode); ?>
    </div>
</div>

<script>
    function displayTimeRemaining() {
        const now = new Date();
        let nextReset = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate(), 6, 0, 0, 0));

        if (now.getTime() >= nextReset.getTime()) {
            nextReset.setUTCDate(nextReset.getUTCDate() + 1);
        }

        const timeRemaining = nextReset.getTime() - now.getTime();

        const hoursRemaining = Math.floor((timeRemaining / (1000 * 60 * 60)) % 24);
        const minutesRemaining = Math.floor((timeRemaining / (1000 * 60)) % 60);
        const secondsRemaining = Math.floor((timeRemaining / 1000) % 60);

        const hoursText = hoursRemaining === 1 ? 'hour' : 'hours';
        const minutesText = minutesRemaining === 1 ? 'minute' : 'minutes';
        const secondsText = secondsRemaining === 1 ? 'second' : 'seconds';

        const textElement = document.getElementById('updateText');
        if (textElement) {
            textElement.textContent = `${hoursRemaining} ${hoursText}, ${minutesRemaining} ${minutesText}, ${secondsRemaining} ${secondsText}`;
        }
    }

    displayTimeRemaining();
    setInterval(displayTimeRemaining, 1000);
</script>
<?php
require 'footer.php';
?>
