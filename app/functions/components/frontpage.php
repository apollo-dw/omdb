<?php
    function RenderFrontPageRatings(mysqli $conn, int $userId, int $mode, mixed $motd) {
        if ($userId !== -1) {
            $stmt = $conn->prepare("
                SELECT r.*, b.DifficultyName, b.SetID, m.Username
                FROM `ratings` r
                INNER JOIN `beatmaps` b ON r.BeatmapID = b.BeatmapID
                INNER JOIN `users` u ON r.UserID = u.UserID
                LEFT JOIN mappernames m ON m.UserID = r.UserID
                WHERE b.Mode = ?
                    AND b.blacklisted = 0
                    AND u.HideRatings = 0
                    AND (
                        u.IsPrivate = 0
                        OR (
                            EXISTS (
                                SELECT 1
                                FROM user_relations ur1
                                WHERE ur1.UserIDFrom = ?
                                AND ur1.UserIDTo = r.UserID
                                AND ur1.type = 1
                            )
                            AND EXISTS (
                                SELECT 1
                                FROM user_relations ur2
                                WHERE ur2.UserIDFrom = r.UserID
                                AND ur2.UserIDTo = ?
                                AND ur2.type = 1
                            )
                        )
                    )
                    AND NOT EXISTS (
                        SELECT 1
                        FROM user_relations ur
                        WHERE r.UserID = ur.UserIDTo AND ur.UserIDFrom = ? AND ur.type = 2
                    )
                    AND (
                        (SELECT OnlyFriendsOnFrontPage FROM users WHERE UserID = ?) = 0
                        OR r.UserID IN (
                            SELECT UserIDTo
                            FROM user_relations
                            WHERE UserIDFrom = ? AND type = 1
                        )
                        OR r.UserID = ?
                    )
                ORDER BY r.FrontFeedTimestamp DESC
                LIMIT 100
            ");
            $stmt->bind_param("iiiiiii", $mode, $userId, $userId, $userId, $userId, $userId, $userId);
        } else {
            $stmt = $conn->prepare("
                SELECT r.*, b.DifficultyName, b.SetID, m.Username
                FROM `ratings` r
                INNER JOIN `beatmaps` b ON r.BeatmapID = b.BeatmapID
                INNER JOIN `users` u ON r.UserID = u.UserID
                LEFT JOIN mappernames m ON m.UserID = r.UserID
                WHERE b.Mode = ?
                    AND b.blacklisted = 0
                    AND u.HideRatings = 0
                    AND u.IsPrivate = 0
                ORDER BY r.FrontFeedTimestamp DESC
                LIMIT 60
            ");
            $stmt->bind_param("i", $mode);
        }
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
        ?>
        <div class="flex-container ratingContainer alternating-bg">
            <div class="flex-child" style="margin-left:0.5em;">
                <a href="/mapset/<?php echo $row["SetID"]; ?>"><img src="https://b.ppy.sh/thumb/<?php echo $row["SetID"]; ?>l.jpg" class="diffThumb"/ onerror="this.onerror=null; this.src='/assets/img/missing-map-thumbnail.png';"></a>
            </div>
            <div class="flex-child">
                <a style="display:flex;" href="/profile/<?php echo $row["UserID"]; ?>">
                    <img class="square-thumb" src="https://s.ppy.sh/a/<?php echo $row["UserID"]; ?>" style="height:24px;width:24px;" title="<?php echo safe_htmlspecialchars($row["Username"] ?? GetUserNameFromId($row["UserID"], $conn), ENT_QUOTES); ?>"/>
                </a>
            </div>
            <div class="flex-child" style="flex:0 0 66%;">
                <a style="display:flex;" href="/profile/<?php echo $row["UserID"]; ?>">
                    <?php echo safe_htmlspecialchars($row["Username"] ?? GetUserNameFromId($row["UserID"], $conn), ENT_QUOTES); ?>
                </a>
                <?php
                    echo RenderUserRating($conn, $row) . " on " . "<a href='/mapset/" . $row["SetID"] . "'>" . safe_htmlspecialchars(mb_strimwidth($row["DifficultyName"], 0, 35, "..."), ENT_QUOTES) . "</a>";
                ?>
                <span>
                    <?php if ($motd['BeatmapID'] == $row["BeatmapID"]) { ?>
                    <span class="tooltip-wrapper">
                        <span class="badge" style="background-color: #c6c69f;" title="Map of the Day">MOTD</span>
                        <span class="tooltip-box">
                            Random map of the day
                        </span>
                    </span>
                    <?php } ?>
                </span>
            </div>
        </div>
        <?php
        }
        $stmt->close();
    }

    function RenderFrontPageComments(mysqli $conn, int $userId, int $mode, array $options = []){
        $defaults = [
            'beatmap'             => true,
            'descriptor_proposal' => true,
            'news'                => true,
            'review'              => true,
            'forum_post'          => true,
            'featured_review'     => true,
        ];

        $opts = array_replace($defaults, $options);
        $enabledSources = array_keys(array_filter(
            [
                'beatmap'             => (bool) $opts['beatmap'],
                'descriptor_proposal' => (bool) $opts['descriptor_proposal'],
                'news'                => (bool) $opts['news'],
                'review'              => (bool) $opts['review'],
                'forum_post'          => (bool) $opts['forum_post'],
            ]
        ));

        if ($enabledSources === []) {
            return;
        }

        $onlyFriends = 0;
        if ($userId !== -1) {
            $stmt = $conn->prepare("SELECT OnlyFriendsOnFrontPage FROM users WHERE UserID = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_row();
            $onlyFriends = $row !== null ? (int) $row[0] : 0;
            $stmt->close();
        }

        if ($opts['featured_review']) {
            $stmt = $conn->prepare("
                SELECT r.ReviewID, r.UserID, r.SetID, r.Comment, r.date, m.Username, bs.Artist, bs.Title
                FROM reviews r
                LEFT JOIN mappernames m ON m.UserID = r.UserID
                LEFT JOIN beatmapsets bs ON bs.SetID = r.SetID
                WHERE r.FeaturedTimestamp IS NOT NULL
                ORDER BY r.FeaturedTimestamp DESC
                LIMIT 1;");
            $stmt->execute();
            $featuredReview = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($featuredReview) {
                ?>
                <div class="flex-container commentContainer" style="width:100%;border:3px dotted var(--main-theme-color-darker);box-sizing:border-box">
                    <div class="flex-container flex-child commentHeader">
                        <div class="flex-child" style="height:24px;width:24px;">
                            <a href="/profile/<?php echo $featuredReview["UserID"]; ?>"><img class="square-thumb" src="https://s.ppy.sh/a/<?php echo $featuredReview["UserID"]; ?>" style="height:24px;width:24px;" title="<?php echo safe_htmlspecialchars($featuredReview["Username"], ENT_QUOTES); ?>"/></a>
                        </div>
                        <div class="flex-child">
                            <a href="/profile/<?php echo $featuredReview["UserID"]; ?>"><?php echo safe_htmlspecialchars($featuredReview["Username"], ENT_QUOTES); ?></a>  on <a href="../../mapset/<?php echo $featuredReview["SetID"]; ?>"><?php echo safe_htmlspecialchars("${featuredReview["Artist"]} - ${featuredReview["Title"]}", ENT_QUOTES); ?></a>
                            <span class="badge" style="background-color: #c6c69f;" title="Featured">Featured Review</span>
                        </div>
                        <div class="flex-child" style="margin-left:auto;">
                            <?php RenderHumanTime($featuredReview["date"]); ?>
                        </div>
                    </div>
                    <div class="flex-child comment" style="min-width:0;overflow: hidden;width: 100%; padding-bottom: 1em;">
                        <div>
                            <a href="../../mapset/<?php echo $featuredReview["SetID"]; ?>"><img src="https://b.ppy.sh/thumb/<?php echo $featuredReview["SetID"]; ?>l.jpg" class="diffThumb" onerror="this.onerror=null; this.src='/assets/img/missing-map-thumbnail.png';" style="height:78px;width:78px;float:left;margin:0.5rem;"></a>
                        </div>
                        <?php
                            $normalized = str_replace("\r\n", "\n", trim($featuredReview["Comment"] ?? ''));
                            $paragraphs = explode("\n", $normalized);
                            $twoParagraphs = implode("\n", array_slice($paragraphs, 0, 3));

                            $isTruncated = count($paragraphs) > 2 || mb_strlen($twoParagraphs) > 600;
                            $previewText = mb_strimwidth($twoParagraphs, 0, 600, '...');
                        ?>

                        <p>
                            <?php echo ParseCommentLinks($conn, $previewText); ?>
                            <?php if ($isTruncated) { ?>
                                <br>
                                <div style="float:right;">
                                    <a href="review/<?php echo $featuredReview['ReviewID']; ?>">read more</a>
                                </div>
                            <?php } ?>
                        </p>
                    </div>
                </div>
                <div></div>
                <?php
            }
        }

        $visibilitySql = "
            WHERE NOT EXISTS (
                SELECT 1
                FROM user_relations r
                WHERE %1\$s.UserID = r.UserIDTo
                AND r.UserIDFrom = ?
                AND r.type = 2
            )
            AND (
                u.IsPrivate = 0
                OR (
                    EXISTS (
                        SELECT 1
                        FROM user_relations ur1
                        WHERE ur1.UserIDFrom = ?
                        AND ur1.UserIDTo = %1\$s.UserID
                        AND ur1.type = 1
                    )
                    AND EXISTS (
                        SELECT 1
                        FROM user_relations ur2
                        WHERE ur2.UserIDFrom = %1\$s.UserID
                        AND ur2.UserIDTo = ?
                        AND ur2.type = 1
                    )
                )
            )
        ";

        $friendsAndModeSql = "
            AND (bs.ModeMask & (1 << ?)) <> 0
            AND (
                ? = 0
                OR %1\$s.UserID IN (
                    SELECT UserIDTo
                    FROM user_relations
                    WHERE UserIDFrom = ? AND type = 1
                )
                OR %1\$s.UserID = ?
            )
        ";

        $branches = [
            'beatmap' => [
                'sql' => "
                    (
                        SELECT
                            c.CommentID AS ItemID,
                            c.UserID,
                            c.SetID,
                            c.Comment,
                            c.date AS date,
                            'beatmap' AS comment_type,
                            NULL AS Name,
                            NULL AS ProposalID,
                            bs.Artist,
                            bs.Title,
                            m.Username
                        FROM comments c
                        JOIN beatmapsets bs ON bs.SetID = c.SetID
                        JOIN users u ON u.UserID = c.UserID
                        LEFT JOIN mappernames m ON m.UserID = c.UserID
                        " . sprintf($visibilitySql, 'c') . "
                        " . sprintf($friendsAndModeSql, 'c') . "
                        ORDER BY c.date DESC
                        LIMIT 40
                    )
                ",
                'types'  => 'iiiiiii',
                'params' => [$userId, $userId, $userId, $mode, $onlyFriends, $userId, $userId],
            ],
            'descriptor_proposal' => [
                'sql' => "
                    (
                        SELECT
                            dpc.CommentID AS ItemID,
                            dpc.UserID,
                            NULL AS SetID,
                            dpc.Comment,
                            dpc.Timestamp AS date,
                            'descriptor_proposal' AS comment_type,
                            p.Name,
                            dpc.ProposalID,
                            NULL AS Artist,
                            NULL AS Title,
                            m.Username
                        FROM descriptor_proposal_comments dpc
                        LEFT JOIN descriptor_proposals p ON p.ProposalID = dpc.ProposalID
                        JOIN users u ON u.UserID = dpc.UserID
                        LEFT JOIN mappernames m ON m.UserID = dpc.UserID
                        " . sprintf($visibilitySql, 'dpc') . "
                        ORDER BY dpc.Timestamp DESC
                        LIMIT 40
                    )
                ",
                'types'  => 'iii',
                'params' => [$userId, $userId, $userId],
            ],
            'news' => [
                'sql' => "
                    (
                        SELECT
                            nc.CommentID AS ItemID,
                            nc.UserID,
                            NULL AS SetID,
                            nc.Comment,
                            nc.Timestamp AS date,
                            'news' AS comment_type,
                            np.Title AS Name,
                            nc.NewsID AS ProposalID,
                            NULL AS Artist,
                            NULL AS Title,
                            m.Username
                        FROM news_comments nc
                        JOIN news_posts np ON np.NewsID = nc.NewsID
                        JOIN users u ON u.UserID = nc.UserID
                        LEFT JOIN mappernames m ON m.UserID = nc.UserID
                        " . sprintf($visibilitySql, 'nc') . "
                        ORDER BY nc.Timestamp DESC
                        LIMIT 40
                    )
                ",
                'types'  => 'iii',
                'params' => [$userId, $userId, $userId],
            ],
            'review' => [
                'sql' => "
                    (
                        SELECT
                            r.ReviewID AS ItemID,
                            r.UserID,
                            r.SetID,
                            r.Comment,
                            r.date AS date,
                            'review' AS comment_type,
                            NULL AS Name,
                            NULL AS ProposalID,
                            bs.Artist,
                            bs.Title,
                            m.Username
                        FROM reviews r
                        JOIN beatmapsets bs ON bs.SetID = r.SetID
                        JOIN users u ON u.UserID = r.UserID
                        LEFT JOIN mappernames m ON m.UserID = r.UserID
                        " . sprintf($visibilitySql, 'r') . "
                        " . sprintf($friendsAndModeSql, 'r') . "
                        ORDER BY r.date DESC
                        LIMIT 40
                    )
                ",
                'types'  => 'iiiiiii',
                'params' => [$userId, $userId, $userId, $mode, $onlyFriends, $userId, $userId],
            ],
            'forum_post' => [
                'sql' => "
                    (
                        SELECT
                            fp.PostID AS ItemID,
                            fp.UserID,
                            NULL AS SetID,
                            fp.Content AS Comment,
                            fp.CreatedAt AS date,
                            'forum_post' AS comment_type,
                            ft.Title AS Name,
                            fp.ThreadID AS ProposalID,
                            NULL AS Artist,
                            NULL AS Title,
                            m.Username
                        FROM forum_posts fp
                        LEFT JOIN forum_threads ft ON ft.ThreadID = fp.ThreadID
                        JOIN users u ON u.UserID = fp.UserID
                        LEFT JOIN mappernames m ON m.UserID = fp.UserID
                        " . sprintf($visibilitySql, 'fp') . "
                        ORDER BY fp.CreatedAt DESC
                        LIMIT 40
                    )
                ",
                'types'  => 'iii',
                'params' => [$userId, $userId, $userId],
            ],
        ];

        $sqlParts = [];
        $types = '';
        $params = [];

        foreach ($enabledSources as $source) {
            $branch = $branches[$source];
            $sqlParts[] = $branch['sql'];
            $types .= $branch['types'];
            array_push($params, ...$branch['params']);
        }

        $query = implode("\nUNION ALL\n", $sqlParts) . "\nORDER BY date DESC\nLIMIT 40;";

        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $username = $row['Username'] ?? GetUserNameFromId((int) $row['UserID'], $conn);
            $safeUsername = safe_htmlspecialchars($username, ENT_QUOTES);

            if ($row['comment_type'] === 'beatmap' || $row['comment_type'] === 'review') {
                $linkID = "/mapset/{$row["SetID"]}";
            } elseif ($row['comment_type'] === 'news') {
                $linkID = "/news/post.php?id={$row["ProposalID"]}";
            } elseif ($row['comment_type'] === 'forum_post') {
                $linkID = "/forum/post/{$row["ProposalID"]}?replyId={$row["ItemID"]}#post-{$row["ItemID"]}";
            } elseif ($row['comment_type'] === 'descriptor_proposal') {
                $linkID = "/descriptor/proposal/?id={$row["ProposalID"]}";
            } else {
                $linkID = '#';
            }
            ?>
            <div class="flex-container ratingContainer alternating-bg">
                <div class="flex-child" style="margin-left:0.5em;">
                    <?php if ($row["comment_type"] === 'beatmap' || $row["comment_type"] === 'review') { ?>
                        <a href="/mapset/<?php echo (int) $row["SetID"]; ?>">
                            <img src="https://b.ppy.sh/thumb/<?php echo (int) $row["SetID"]; ?>l.jpg"
                                class="diffThumb"
                                onerror="this.onerror=null; this.src='/assets/img/missing-map-thumbnail.png';"
                                loading="lazy"/>
                        </a>
                    <?php } elseif ($row["comment_type"] === 'news') { ?>
                        <div style="height: 32px;width: 32px;font-size: 16px;text-align:center;line-height: 32px;">
                            <i class="icon-list-alt"></i>
                        </div>
                    <?php } elseif ($row["comment_type"] === 'descriptor_proposal') { ?>
                        <div style="height: 32px;width: 32px;font-size: 16px;text-align:center;line-height: 32px;">
                            <i class="icon-pencil"></i>
                        </div>
                    <?php } elseif ($row["comment_type"] === 'forum_post') { ?>
                        <div style="height: 32px;width: 32px;font-size: 16px;text-align:center;line-height: 32px;">
                            <i class="icon-comments-alt"></i>
                        </div>
                    <?php } ?>
                </div>

                <div class="flex-child">
                    <div>
                        <a href="/profile/<?php echo (int) $row["UserID"]; ?>">
                            <img class="square-thumb" src="https://s.ppy.sh/a/<?php echo (int) $row["UserID"]; ?>"
                                style="height:24px;width:24px;"
                                title="<?php echo $safeUsername; ?>"
                                loading="lazy"/>
                            <span><?php echo $safeUsername; ?></span>
                        </a>

                        <span>
                            <?php if ($row["comment_type"] === 'descriptor_proposal') { ?>
                                on <a href="<?php echo $linkID; ?>"><?php echo safe_htmlspecialchars((string) $row["Name"], ENT_QUOTES); ?> descriptor</a>
                            <?php } elseif ($row["comment_type"] === 'news') { ?>
                                on <a href="<?php echo $linkID; ?>"><?php echo safe_htmlspecialchars((string) $row["Name"], ENT_QUOTES); ?></a>
                            <?php } elseif ($row["comment_type"] === 'review') { ?>
                                reviewed <a href="/mapset/<?php echo (int) $row["SetID"]; ?>"><?php echo safe_htmlspecialchars($row["Artist"] . " - " . $row["Title"], ENT_QUOTES); ?></a>
                            <?php } elseif ($row["comment_type"] === 'forum_post') { ?>
                                replied to forum thread <a href="<?php echo $linkID; ?>"><?php echo safe_htmlspecialchars((string) $row["Name"], ENT_QUOTES); ?></a>
                            <?php } ?>
                        </span>
                    </div>

                    <div style="flex:0 0 auto;text-overflow:ellipsis;min-width:0%;">
                        <a style="color:white;" href="<?php echo $linkID; ?>">
                            <?php
                            if ($row["comment_type"] === 'review') {
                                $excerpt = implode("\n\n", array_slice(preg_split('/\R\s*\R/', (string) $row["Comment"]), 0, 2));
                                echo ParseShortLinks($conn, nl2br(safe_htmlspecialchars(mb_strimwidth($excerpt, 0, 460, '...'), ENT_QUOTES)), false);
                            } else {
                                echo ParseShortLinks($conn, safe_htmlspecialchars(mb_strimwidth((string) $row["Comment"], 0, 180, "..."), ENT_QUOTES), false);
                            }
                            ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php
        }

        $stmt->close();
    }

    function RenderFrontPageMostRatedSets(mysqli $conn, int $mode) {
        $stmt = $conn->prepare("
                SELECT
                    b.BeatmapID,
                    b.SetID,
                    s.Title,
                    b.DifficultyName,
                    top_maps.num_ratings
                FROM (
                    SELECT r.BeatmapID, COUNT(*) as num_ratings
                    FROM ratings r
                    JOIN beatmaps b ON r.BeatmapID = b.BeatmapID
                    WHERE r.date >= NOW() - INTERVAL 1 WEEK
                    AND b.Mode = ?
                    AND b.blacklisted = 0
                    GROUP BY r.BeatmapID
                    ORDER BY num_ratings DESC
                    LIMIT 25
                ) AS top_maps
                JOIN beatmaps b ON top_maps.BeatmapID = b.BeatmapID
                JOIN beatmapsets s ON b.SetID = s.SetID
                ORDER BY top_maps.num_ratings DESC;");
        $stmt->bind_param("i", $mode);
        $stmt->execute();
        $result = $stmt->get_result();

        $usedSets = array();

        while ($row = $result->fetch_assoc()) {
            if (in_array($row["SetID"], $usedSets)) {
                continue;
            }
            ?>
            <div class="flex-container ratingContainer alternating-bg" style="height:4em;">
                <div class="flex-child" style="min-width:2em;text-align:center;">
                    #<?php echo sizeof($usedSets) + 1; ?>
                </div>
                <div class="flex-child">
                    <a href="/mapset/<?php echo $row["SetID"]; ?>">
                        <img src="https://b.ppy.sh/thumb/<?php echo $row["SetID"]; ?>l.jpg"
                        class="diffThumb"
                        onerror="this.onerror=null; this.src='/assets/img/missing-map-thumbnail.png';"
                        loading="lazy" />
                    </a>
                </div>
                <div class="flex-child" style="text-overflow: ellipsis;overflow:hidden;">
                    <a href="/mapset/<?php echo $row["SetID"]; ?>"><?php echo safe_htmlspecialchars("{$row["Title"]} [{$row["DifficultyName"]}]", ENT_QUOTES);?></a>
                </div>
                <div class="flex-child" style="margin-left: auto;text-align:right;min-width:6em;">
                    <?php echo $row["num_ratings"];?> ratings
                </div>
            </div>
            <?php
            if (sizeof($usedSets) == 9) {
                break;
            }

            $usedSets[] = $row["SetID"];
        }
        $stmt->close();
    }

    function RenderFrontPageRecentlyRankedSets(mysqli $conn, int $mode){
        echo '<div class="flex-container map-card-strip feature-strip-map-cards">';
        $usedSets = array();
        $stmt = $conn->prepare("SELECT SetID, Metadata, CreatorID, Timestamp, m.Username FROM cache_home_recent_maps c LEFT JOIN mappernames m ON m.UserID = c.CreatorID WHERE Mode = ? ORDER BY Timestamp DESC;");
        $stmt->bind_param("i", $mode);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            if (in_array($row["SetID"], $usedSets)) {
                continue;
            }
            if (sizeof($usedSets) >= 8) {
                break;
            }

            $artist = $row["Username"] ?? GetUserNameFromId($row["CreatorID"], $conn);
            ?>
            <div class="flex-child map-card">
                <a href="/mapset/<?php echo $row["SetID"]; ?>">
                    <img src="https://b.ppy.sh/thumb/<?php echo $row["SetID"]; ?>l.jpg"
                    class="diffThumb"
                    style="aspect-ratio: 1 / 1;width:90%;height:auto;"
                    onerror="this.onerror=null; this.src='/assets/img/missing-map-thumbnail.png';"
                    loading="lazy" />
                </a><br>
                <span class="subText">
                    <a href="/mapset/<?php echo $row["SetID"]; ?>"><?php echo safe_htmlspecialchars($row["Metadata"], ENT_QUOTES); ?></a><br>
                    by <a href="/profile/<?php echo $row["CreatorID"]; ?>"><?php echo safe_htmlspecialchars($artist, ENT_QUOTES); ?></a> <br>
                    <?php RenderHumanTime($row["Timestamp"]); ?>
                </span>
            </div>
            <?php
            $usedSets[] = $row["SetID"];
        }
        $stmt->close();
    echo '</div>';
    }

    function RenderFrontPageMOTD(mysqli $conn, mixed $motd) {
        ?>
        <div class="home-panel" style="background-color: darkslategray;padding: 0.5em;box-sizing:border-box;">
            <h2 style="margin-top:0;">Random Map of the Day</h2>
            <?php
                if ($motd != null) {
                    $stmt = $conn->prepare("
                        SELECT
                            bd.DescriptorID,
                            d.Name,
                            d.ShortDescription
                        FROM beatmap_descriptors bd
                        JOIN descriptors d ON bd.DescriptorID = d.DescriptorID
                        WHERE bd.BeatmapID = ?
                        ORDER BY bd.Weight DESC, bd.DescriptorID
                        LIMIT 5
                    ");
                    $stmt->bind_param("i", $motd["BeatmapID"]);
                    $stmt->execute();
                    $motdDescriptorResult = $stmt->get_result();
                    $stmt->close();
                }
            ?>
            <?php if ($motd != null) {
                $motdYear = date("Y", strtotime($motd['DateRanked']));
            ?>
            <div style="width:100%;text-align:center;">
                <a href="/mapset/<?php echo $motd["SetID"]; ?>">
                    <img src="https://assets.ppy.sh/beatmaps/<?php echo $motd["SetID"]; ?>/covers/cover.jpg"
                    style="width:100%;"
                    onerror="this.onerror=null; this.src='/assets/img/missing-map-thumbnail.png';"
                    loading="lazy" />
                </a>
                <br><br>
                <b><a href="/mapset/<?php echo $motd["SetID"]; ?>"><?php echo safe_htmlspecialchars("{$motd["Title"]} [{$motd["DifficultyName"]}]", ENT_QUOTES);?></a></b><br>
                by <?php RenderBeatmapCreators($motd['BeatmapID'], $conn); ?> <br>
                <span class="subText map-descriptors">
                    <?php
                    $motdDescriptorLinks = array();

                    while ($descriptor = $motdDescriptorResult->fetch_assoc()) {
                        $name = safe_htmlspecialchars($descriptor["Name"]);
                        $id = (int)$descriptor["DescriptorID"];
                        $shortDescription = ParseShortLinks($conn, safe_htmlspecialchars($descriptor["ShortDescription"]), false);

                        $descriptorLink = '<span class="tooltip-wrapper">'
                        . '<a style="color:inherit;" href="../descriptor/?id=' . $id . '">' . $name . '</a>'
                        . '<span class="tooltip-box">' . $shortDescription . '</span>'
                        . '</span>';

                        $motdDescriptorLinks[] = $descriptorLink;
                    }

                    echo implode(', ', $motdDescriptorLinks);
                    ?>
                </span>
                <br><br>
                Ranked <?php echo date("M jS, Y", strtotime($motd['DateRanked'])); ?> <br>
                <?php if ($motd["RatingCount"] > 0) { ?>
                    <b><?php echo number_format((float)$motd["WeightedAvg"], 2); ?></b> <span class="subText">/ 5.00 from <span style="color:white"><?php echo $motd["RatingCount"]; ?></span> votes</span><br>
                    <?php if ($motd["ChartRank"] != null) { ?>
                        <b>#<?php echo $motd["ChartYearRank"]; ?></b> for <a href="/charts/?y=<?php echo $motdYear;?>&p=<?php echo ceil($motd["ChartYearRank"] / 50); ?>"><?php echo $motdYear;?></a>, <b>#<?php echo $motd["ChartRank"]; ?></b> <a href="/charts/?y=all-time&p=<?php echo ceil($motd["ChartRank"] / 50); ?>">overall</a><br>
                    <?php } ?>
                <?php } else { ?>
                    <span class="subText" style="color:white;">No ratings yet! Be the first!</span><br>
                <?php } ?>
                <br>
                <span class="subText">Resets in <span id="updateText"></span></span>
            </div>
            <?php } else {
                echo "No maps found?! :(";
            } ?>
        </div>
        <?php
    }

    function RenderFrontPageHighestChartingMap(mysqli $conn, int $mode) {
        ?>
        <div class="home-panel" style="background-color: darkslategray;padding: 0.5em;box-sizing:border-box;">
            <h2 style="margin-top:0;">Highest charting map of the week</h2>
            <?php
                $stmt = $conn->prepare(
                    "SELECT b.BeatmapID, b.SetID, s.DateRanked, b.DifficultyName, b.WeightedAvg, b.RatingCount, b.ChartRank, b.ChartYearRank, s.Title
                            FROM beatmaps b
                            JOIN cache_home_best_map c ON b.BeatmapID = c.BeatmapID
                            JOIN beatmapsets s on b.SetID = s.SetID
                            WHERE
                                b.Rating IS NOT NULL
                                AND b.Mode = ?
                            LIMIT 1;");
                $stmt->bind_param("i", $mode);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows >= 1) {
                    $result = $result->fetch_assoc();
                    $year = date("Y", strtotime($result['DateRanked']));

                    $stmt = $conn->prepare("
                        SELECT
                            bd.DescriptorID,
                            d.Name,
                                        d.ShortDescription
                        FROM beatmap_descriptors bd
                        JOIN descriptors d ON bd.DescriptorID = d.DescriptorID
                        WHERE bd.BeatmapID = ?
                        ORDER BY bd.Weight DESC, bd.DescriptorID
                        LIMIT 5
                    ");
                    $stmt->bind_param("i", $result["BeatmapID"]);
                    $stmt->execute();
                    $descriptorResult = $stmt->get_result();
                } else {
                    $result = null;
                }

                $stmt->close();
            ?>
            <?php if ($result != null) { ?>
            <div style="width:100%;text-align:center;">
                <a href="/mapset/<?php echo $result["SetID"]; ?>">
                    <img src="https://assets.ppy.sh/beatmaps/<?php echo $result["SetID"]; ?>/covers/cover.jpg"
                    style="width:100%;"
                    onerror="this.onerror=null; this.src='/assets/img/missing-map-thumbnail.png';"
                    loading="lazy" />
                </a>
                <br><br>
                <b><a href="/mapset/<?php echo $result["SetID"]; ?>"><?php echo safe_htmlspecialchars("{$result["Title"]} [{$result["DifficultyName"]}]", ENT_QUOTES);?></a></b><br>
                by <?php RenderBeatmapCreators($result['BeatmapID'], $conn); ?> <br>
                <span class="subText map-descriptors">
                    <?php
                    $descriptorLinks = array();

                    while ($descriptor = $descriptorResult->fetch_assoc()) {
                        $name = safe_htmlspecialchars($descriptor["Name"]);
                        $id = (int)$descriptor["DescriptorID"];
                        $shortDescription = ParseShortLinks($conn, safe_htmlspecialchars($descriptor["ShortDescription"]), false);

                        $descriptorLink = '<span class="tooltip-wrapper">'
                        . '<a style="color:inherit;" href="../descriptor/?id=' . $id . '">' . $name . '</a>'
                        . '<span class="tooltip-box">' . $shortDescription . '</span>'
                        . '</span>';

                        $descriptorLinks[] = $descriptorLink;
                    }

                    echo implode(', ', $descriptorLinks);
                    ?>
                </span>
                <br><br>
                Ranked <?php echo date("M jS, Y", strtotime($result['DateRanked'])); ?> <br>
                <b><?php echo number_format((float)$result["WeightedAvg"], 2); ?></b> <span class="subText">/ 5.00 from <span style="color:white"><?php echo $result["RatingCount"]; ?></span> votes</span><br>
                <b>#<?php echo $result["ChartYearRank"]; ?></b> for <a href="/charts/?y=<?php echo $year;?>&p=<?php echo ceil($result["ChartYearRank"] / 50); ?>"><?php echo $year;?></a>, <b>#<?php echo $result["ChartRank"]; ?></b> <a href="/charts/?y=all-time&p=<?php echo ceil($result["ChartRank"] / 50); ?>">overall</a><br>
            </div>
            <?php } else {
                echo "no maps for this week :(";
            } ?>
        </div>
        <?php
    }

    // hardcoded to be sidebar for now
    function RenderLatestNewsWidget(mysqli $conn){
    ?>
        <aside class="feature-strip-sidebar column-when-mobile">
            <div>
                <h3 class="feature-strip-sidebar-title">Latest News</h3>
                <hr class="feature-strip-divider">
                <?php
                    $newsStmt = $conn->prepare("SELECT
                            n.NewsID,
                            n.Title,
                            n.Content,
                            n.DateCreated,
                            u.Username,
                            (
                                SELECT COUNT(*)
                                FROM news_comments c
                                WHERE c.NewsID = n.NewsID
                            ) AS CommentsCount
                        FROM news_posts n
                        LEFT JOIN users u ON u.UserID = n.AuthorID
                        ORDER BY n.DateCreated DESC
                        LIMIT 1
                    ");
                    $newsStmt->execute();
                    $newsPost = $newsStmt->get_result()->fetch_assoc();
                    $newsStmt->close();

                    if ($newsPost) {
                        $newsDate = date("M j, Y H:i", strtotime($newsPost["DateCreated"]));
                        $previewText = mb_strimwidth($newsPost["Content"], 0, 200, "…");
                ?>
                    <b><a href="news/post.php?id=<?php echo $newsPost["NewsID"]; ?>">
                        <?php echo safe_htmlspecialchars($newsPost["Title"], ENT_QUOTES); ?>
                    </a></b>
                    <br>
                    <span class="subText">
                        <?php echo $newsDate; ?> - <?php echo safe_htmlspecialchars($newsPost["Username"], ENT_QUOTES); ?>
                    </span>
                    <br>
                    <span class="subText">
                        <?php echo $newsPost["CommentsCount"]; ?> comment<?php echo $newsPost["CommentsCount"] == 1 ? "" : "s"; ?>
                    </span>
                    <br><br>
                    <div style="font-size:0.85em;word-break:break-word;">
                        <?php echo nl2br(safe_htmlspecialchars($previewText, ENT_QUOTES)); ?>
                    </div>
                <?php } else { ?>
                    <span class="subText">No news yet</span>
                <?php } ?>
            </div>
            <div style="text-align:right;">
                <a href="/news/" style="font-size:0.85em;">View all news →</a>
            </div>
        </aside>
    <?php
    }

    /* components above */
    /* layouts below */
