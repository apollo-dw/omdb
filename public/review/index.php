<?php
    require_once __DIR__ . '/../../app/base.php';

    $reviewId = GetIntParam('id', -1, "How dare you");

    $stmt = $conn->prepare("
        SELECT r.ReviewID, r.UserID, r.SetID, r.Comment, r.date, m.Username, bs.Artist, bs.Title
        FROM reviews r
        LEFT JOIN mappernames m ON m.UserID = r.UserID
        LEFT JOIN beatmapsets bs ON bs.SetID = r.SetID
        WHERE r.ReviewID = ?
    ");

    $stmt->bind_param("i", $reviewId);
    $stmt->execute();
    $review = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (is_null($review)) {
        http_response_code(404);
        exit();
    }

    $PageTitle = "Review";
    require '../header.php';

    $stmt = $conn->prepare("
        SELECT
            COUNT(*) AS totalHearts,
            SUM(CASE WHEN UserID = ? THEN 1 ELSE 0 END) AS userLiked,
            GROUP_CONCAT(UserID) AS heartedUsers
        FROM review_hearts
        WHERE ReviewID = ?
    ");
    $stmt->bind_param("ii", $userId, $reviewId);
    $stmt->execute();

    $heartData = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $reviewHeartCount = (int)$heartData['totalHearts'];
    $userHasLikedReview = ((int)$heartData['userLiked']) > 0;

    $heartedUserIds = [];
    if (!empty($heartData['heartedUsers'])) {
        $heartedUserIds = array_map('intval', explode(',', $heartData['heartedUsers']));
    }
    $heartedUsernames = [];

    foreach ($heartedUserIds as $uid) {
        $heartedUsernames[] =
            "<span style='white-space: nowrap;'>" .
            safe_htmlspecialchars(GetUserNameFromId($uid, $conn), ENT_QUOTES) .
            "</span>";
    }

    $heartedUsernamesString = implode(", ", $heartedUsernames);
?>

<h1>Review for <a href="../../mapset/<?php echo $review["SetID"]; ?>"><?php echo safe_htmlspecialchars("${review["Artist"]} - ${review["Title"]}", ENT_QUOTES); ?></a></h1>
<span class="subText">
    by
    <a href="/profile/<?php echo $review["UserID"]; ?>"><img class="square-thumb" src="https://s.ppy.sh/a/<?php echo $review["UserID"]; ?>" style="height:24px;width:24px;" title="<?php echo safe_htmlspecialchars(GetUserNameFromId($review["UserID"], $conn), ENT_QUOTES); ?>"/></a>
    <a href="/profile/<?php echo $review["UserID"]; ?>"><?php echo safe_htmlspecialchars($review["Username"], ENT_QUOTES); ?></a>
</span>
<span class='subText copyable' style='float:right;'>[Review<?php echo $review["ReviewID"]; ?>]</span>
<hr>

<div class="flex-container commentContainer" style="width:75%; margin:auto;">
    <div class="flex-container flex-child commentHeader">
        <div class="flex-child" style="height:24px;width:24px;">
            <a href="/profile/<?php echo $review["UserID"]; ?>"><img class="square-thumb" src="https://s.ppy.sh/a/<?php echo $review["UserID"]; ?>" style="height:24px;width:24px;" title="<?php echo safe_htmlspecialchars(GetUserNameFromId($review["UserID"], $conn), ENT_QUOTES); ?>"/></a>
        </div>
        <div class="flex-child">
            <a href="/profile/<?php echo $review["UserID"]; ?>"><?php echo safe_htmlspecialchars(GetUserNameFromId($review["UserID"], $conn), ENT_QUOTES); ?></a>  on <a href="../../mapset/<?php echo $review["SetID"]; ?>"><?php echo safe_htmlspecialchars("${review["Artist"]} - ${review["Title"]}", ENT_QUOTES); ?></a>
        </div>
        <div class="flex-child" style="margin-left:auto;">
            <?php RenderHumanTime($review["date"]); ?>
        </div>
    </div>
    <div class="flex-child comment" style="min-width:0;overflow: hidden;width: 100%; background-color: var(--main-theme-color);">
        <div>
            <a href="../../mapset/<?php echo $review["SetID"]; ?>"><img src="https://b.ppy.sh/thumb/<?php echo $review["SetID"]; ?>l.jpg" class="diffThumb" onerror="this.onerror=null; this.src='/assets/img/missing-map-thumbnail.png';" style="height:120px;width:120px;float:left;margin:0.5rem;"></a>
        </div>
        <p><?php echo ParseCommentLinks($conn, $review["Comment"]); ?></p>
        <span class='subText copyable'>[Review<?php echo $review["ReviewID"]; ?>]</span>
        <div style="float:right;">
            <div class="tooltip-wrapper" style="float:right;">
                <span class="subText">[<?php echo $reviewHeartCount; ?>]</span>

                <?php if ($loggedIn) { ?>
                    <i
                        style="cursor: pointer;"
                        id="review-heart"
                        class="icon-heart<?php if (!$userHasLikedReview) {
                            echo "-empty";
                        } ?>"
                        value="<?php echo $review["ReviewID"]; ?>"
                    ></i>
                <?php } else { ?>
                    <i class="icon-heart-empty"></i>
                <?php } ?>

                <?php if ($heartedUsernamesString) { ?>
                    <div class="tooltip-box">
                        <?php echo $heartedUsernamesString; ?>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>

<script>
    $('#review-heart').on('click', function() {
        var $this = $(this);
        $.ajax({
            type: 'POST',
            url: '../mapset/HeartReview.php',
            data: { rID:  $this.attr('value') },
            dataType: 'json',
            success: function(response) {
                if (response.state === 1) {
                    $('#review-heart').removeClass('icon-heart-empty').addClass('icon-heart');
                } else if (response.state === 0) {
                    $('#review-heart').removeClass('icon-heart').addClass('icon-heart-empty');
                }
            }
        });
    });
</script>

<?php
    require '../footer.php';
?>
