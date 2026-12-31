<?php
/** Renders played/remaining games and points progress from the selected standings snapshot. */
// Uses the selected table snapshot, never a separate live-data query.
$trackerPlayed = max(0, (int)$games_played);
$trackerTotalGames = (int)$trackerTotalGames;
$trackerRemaining = max(0, $trackerTotalGames - $trackerPlayed);
$trackerPoints = (int)$team['points'];
$trackerResultPoints = $trackerScoring ?? ['win' => 3, 'draw' => 1, 'loss' => 0];
$trackerWinPoints = max($trackerResultPoints);
$trackerAvailable = $trackerRemaining * $trackerWinPoints;
$trackerMaxPoints = $trackerTotalGames * $trackerWinPoints;
$trackerMaximum = $trackerPoints + $trackerAvailable;
$trackerPercent = min(100, max(0, $trackerPlayed / max(1, $trackerTotalGames) * 100));
$trackerPace = $trackerPlayed > 0 ? $trackerPoints / $trackerPlayed : null;
$trackerProjection = $trackerPace === null ? null : min($trackerMaximum, max($trackerPoints + min($trackerResultPoints) * $trackerRemaining, $trackerPoints + $trackerPace * $trackerRemaining));
$trackerPhase = $trackerRemaining === 0 ? 'Season complete' : ($trackerPlayed === 0 ? 'Season not started' : ($trackerPlayed < $halfway_point ? 'First half' : ($trackerPlayed === $halfway_point ? 'Halfway reached' : 'Second half')));

// Competition length drives the season maximum: 38 games → 114 pts, 46 games → 138 pts.
$trackerLeagueProfiles = [
    38 => 'Premier League',
    46 => 'EFL / National League',
];
$trackerLeagueName = $trackerLeagueProfiles[$trackerTotalGames] ?? null;
$trackerSeasonMaxPoints = $trackerTotalGames * $trackerWinPoints;

// ---- Target Mappings for Each Tracker -------------------------------------
// SEASON TRACKER TARGETS (full season context)
$trackerSeasonTargets = [
    20 => '20-point benchmark',
    30 => '30-point benchmark',
    38 => 'Safety target',
    40 => 'Extended safety',
    45 => 'Mathematical safety',
    50 => 'Top half',
    55 => 'Upper half',
    60 => 'European places',
    65 => 'Top 4',
    70 => 'Title challenge',
    75 => 'Title contention',
    80 => 'Title certain',
    85 => 'Title dominance',
    90 => 'Record pursuit',
    $trackerSeasonMaxPoints => 'Maximum',
];

// 1ST HALF TRACKER TARGETS (halfway context)
$trackerHalfMaxPoints = $halfway_point * $trackerWinPoints;
$trackerFirstHalfTargets = [
    (int)ceil($halfway_point * 0.25) => '25% of halfway',
    (int)ceil($halfway_point * 0.5) => '50% of halfway',
    (int)ceil($halfway_point * 0.75) => '75% of halfway',
    $halfway_point => 'Halfway target',
    20 => '20-point benchmark',
    25 => '25-point benchmark',
    30 => '30-point benchmark',
    35 => '35-point benchmark',
    $trackerHalfMaxPoints => '1st Half Max',
];

// 2ND HALF TRACKER TARGETS (second half context)
$trackerSecondHalfTotalGames = $trackerTotalGames - $halfway_point;
$trackerSecondHalfMaxPoints = $trackerSecondHalfTotalGames * $trackerWinPoints;
$trackerSecondHalfTargets = [
    (int)ceil($trackerSecondHalfTotalGames * 0.25) => '25% of 2nd half',
    (int)ceil($trackerSecondHalfTotalGames * 0.5) => '50% of 2nd half',
    (int)ceil($trackerSecondHalfTotalGames * 0.75) => '75% of 2nd half',
    $trackerSecondHalfTotalGames => '2nd half target',
    20 => '20-point benchmark',
    25 => '25-point benchmark',
    30 => '30-point benchmark',
    35 => '35-point benchmark',
    $trackerSecondHalfMaxPoints => '2nd Half Max',
];

// Add safety targets if defined
if (isset($full_season_safety_target) && $full_season_safety_target > 0) {
    $trackerSeasonTargets[(int)$full_season_safety_target] = 'Safety target';
}
if (isset($extended_season_safety_target) && $extended_season_safety_target > 0) {
    $trackerSeasonTargets[(int)$extended_season_safety_target] = 'Extended safety';
}
if (isset($mathematical_season_safety_target) && $mathematical_season_safety_target > 0) {
    $trackerSeasonTargets[(int)$mathematical_season_safety_target] = 'Mathematical safety';
}
if (isset($european_season_safety_target) && $european_season_safety_target > 0) {
    $trackerSeasonTargets[(int)$european_season_safety_target] = 'European target';
}
if (isset($title_season_safety_target) && $title_season_safety_target > 0) {
    $trackerSeasonTargets[(int)$title_season_safety_target] = 'Title target';
}

$trackerBaseMilestones = [5, 10, 15, 19, 20, 23, 25, 30, 35, (int)$full_season_safety_target, (int)$extended_season_safety_target, (int)$guaranteed_season_safety_target, (int)$mathematical_season_safety_target, (int)$top_half_season_safety_target, 55, (int)$european_season_safety_target, 65, (int)$title_season_safety_target, 75, 80, 85, 90, 95, 100, 105, 110];

if ($trackerSeasonMaxPoints > 0) {
    // Drop any milestone beyond the league's true maximum, then append the maximum itself.
    $trackerMilestones = array_values(array_unique(array_filter(
        $trackerBaseMilestones,
        function ($trackerMilestone) use ($trackerSeasonMaxPoints) {
            return $trackerMilestone > 0 && $trackerMilestone <= $trackerSeasonMaxPoints;
        }
    )));
    $trackerMilestones[] = $trackerSeasonMaxPoints;
    $trackerMilestones = array_values(array_unique($trackerMilestones));
    sort($trackerMilestones);
} else {
    $trackerMilestones = array_values(array_unique($trackerBaseMilestones));
    sort($trackerMilestones);
}

// Phase badge parts: phase · percent · league (league omitted when unknown).
$trackerPhaseBadge = $trackerPhase . ' · ' . round($trackerPercent, 1) . '%';
if ($trackerLeagueName !== null) {
    $trackerPhaseBadge .= ' · ' . $trackerLeagueName;
}

// ---- Halfway tracker ------------------------------------------------------
// Same maths, but the finish line is the halfway point instead of the season.
$trackerHalfPlayed    = min($trackerPlayed, $halfway_point);
$trackerHalfRemaining = max(0, $halfway_point - $trackerPlayed);
$trackerHalfAvailable = $trackerHalfRemaining * $trackerWinPoints;
$trackerHalfReached   = $trackerPlayed >= $halfway_point;
$trackerHalfPercent   = min(100, max(0, $trackerPlayed / max(1, $halfway_point) * 100));

// CRITICAL FIX: Get actual first half points from halfway points table
// This should be stored when season data was last updated past halfway
// First check if we have the necessary variables defined
$db = new SQLite3('football-stats.sqlite3');
$competition_code = $team['competition_code']; // This should be dynamically set based on current view
$season_label = $team['season_label']; // This should be dynamically set based on current view
$team_name = $team['team_name']; // From your team data

// Query halfway points
$halfway_points_stmt = $db->prepare("SELECT points FROM team_halfway_points WHERE competition_code = ? AND season_label = ? AND team_name = ?");
$halfway_points_stmt->bindValue(1, $competition_code);
$halfway_points_stmt->bindValue(2, $season_label);
$halfway_points_stmt->bindValue(3, $team_name);
$result = $halfway_points_stmt->execute();
$halfway_data = $result->fetchArray(SQLITE3_ASSOC);

if ($halfway_data) {
    $trackerHalfPoints = (int)$halfway_data['points'];
} else {
    // Estimate if no halfway data available
    $estimatedHalfPoints = $trackerPace !== null ? round($trackerPace * $halfway_point) : min($trackerPoints, $trackerHalfMaxPoints);
    $trackerHalfPoints = max(0, min($trackerPoints, $estimatedHalfPoints));
}

// Close database connection
$db->close();

$trackerHalfProjection = $trackerPace === null ? null : min($trackerHalfMaxPoints, $trackerHalfPoints + $trackerPace * $trackerHalfRemaining);
$trackerHalfPhase = $trackerHalfReached ? 'First half complete' : ($trackerPlayed === 0 ? 'Not started' : 'In progress');
$trackerHalfPhaseBadge = $trackerHalfPhase . ' · ' . round($trackerHalfPercent, 1) . '%';
if ($trackerLeagueName !== null) {
    $trackerHalfPhaseBadge .= ' · ' . $trackerLeagueName;
}

// Halfway milestones: same base list, capped at the halfway maximum, plus that maximum.
$trackerHalfMilestones = array_values(array_unique(array_filter(
    $trackerBaseMilestones,
    function ($trackerMilestone) use ($trackerHalfMaxPoints) {
        return $trackerMilestone > 0 && $trackerMilestone <= $trackerHalfMaxPoints;
    }
)));
if ($trackerHalfMaxPoints > 0) {
    $trackerHalfMilestones[] = $trackerHalfMaxPoints;
}
$trackerHalfMilestones = array_values(array_unique($trackerHalfMilestones));
sort($trackerHalfMilestones);

// ---- Second Half tracker --------------------------------------------------
$trackerSecondHalfPlayed = max(0, min($trackerSecondHalfTotalGames, $trackerPlayed - $halfway_point));
$trackerSecondHalfRemaining = max(0, $trackerSecondHalfTotalGames - $trackerSecondHalfPlayed);
$trackerSecondHalfAvailable = $trackerSecondHalfRemaining * $trackerWinPoints;

// CRITICAL FIX: Calculate second half points properly using actual halfway points
if ($trackerHalfPoints !== 'N/A' && is_numeric($trackerHalfPoints)) {
    $trackerSecondHalfPoints = max(0, $trackerPoints - $trackerHalfPoints);
} else {
    // No halfway data - use estimated season progress
    $trackerSecondHalfPoints = max(0, $trackerPoints - (int)round($trackerPace * $halfway_point));
}

$trackerSecondHalfReached = $trackerPlayed > $halfway_point;
$trackerSecondHalfPercent = $trackerSecondHalfTotalGames > 0 ? min(100, max(0, $trackerSecondHalfPlayed / max(1, $trackerSecondHalfTotalGames) * 100)) : 0;
$trackerSecondHalfPace = $trackerSecondHalfPlayed > 0 ? ($trackerSecondHalfPoints / $trackerSecondHalfPlayed) : null;
$trackerSecondHalfProjection = $trackerSecondHalfPace === null ? null : min($trackerSecondHalfMaxPoints, $trackerSecondHalfPoints + $trackerSecondHalfPace * $trackerSecondHalfRemaining);
$trackerSecondHalfPhase = $trackerSecondHalfReached 
    ? ($trackerSecondHalfRemaining === 0 ? 'Second half complete' : 'Second half in progress') 
    : 'Second half not started';
$trackerSecondHalfPhaseBadge = $trackerSecondHalfPhase . ' · ' . round($trackerSecondHalfPercent, 1) . '%';
if ($trackerLeagueName !== null) {
    $trackerSecondHalfPhaseBadge .= ' · ' . $trackerLeagueName;
}

// Second half milestones: same base list, capped at second half maximum
$trackerSecondHalfMilestones = array_values(array_unique(array_filter(
    $trackerBaseMilestones,
    function ($trackerMilestone) use ($trackerSecondHalfMaxPoints) {
        return $trackerMilestone > 0 && $trackerMilestone <= $trackerSecondHalfMaxPoints;
    }
)));
if ($trackerSecondHalfMaxPoints > 0) {
    $trackerSecondHalfMilestones[] = $trackerSecondHalfMaxPoints;
}
$trackerSecondHalfMilestones = array_values(array_unique($trackerSecondHalfMilestones));
sort($trackerSecondHalfMilestones);

// Maximum achievable from current points: current points plus every remaining game won.
$trackerMaxAchievable = $trackerPoints + $trackerAvailable;
$trackerHalfMaxAchievable = $trackerHalfReached
    ? $trackerHalfMaxPoints
    : min($trackerHalfMaxPoints, $trackerHalfPoints + $trackerHalfAvailable);
$trackerSecondHalfMaxAchievable = $trackerSecondHalfPoints + $trackerSecondHalfAvailable;

// Check if we have valid data to display trackers
$showSeasonTracker = true; // Always show season tracker
$showFirstHalfTracker = $trackerHalfPlayed > 0 || $trackerHalfRemaining > 0;
$showSecondHalfTracker = $trackerSecondHalfPlayed > 0 || $trackerSecondHalfRemaining > 0;
?>
<style>
.tracker-progress { background:linear-gradient(135deg,#252a38,#2e3136); color:#fff; border:1px solid #596174; }
.tracker-progress + .tracker-progress { margin-top:24px; }
.tracker-progress .tracker-heading { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; }
.tracker-progress h2 { margin:0; color:#fff; }
.tracker-progress .tracker-phase { padding:6px 12px; border-radius:20px; background:#404854; color:#fff; }
.tracker-progress .tracker-metrics { display:grid; grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); gap:12px; margin:20px 0; }
.tracker-progress .tracker-metric { background:#222732; border-radius:8px; padding:14px; }
.tracker-progress .tracker-metric strong { display:block; font-size:28px; color:#fff; margin:5px 0; }
.tracker-progress .tracker-muted { color:#d0d5df; font-size:14px; }
.tracker-progress .tracker-bar { height:18px; background:#454d5c; border-radius:10px; position:relative; overflow:hidden; }
.tracker-progress .tracker-fill { height:100%; background:linear-gradient(90deg,#7385ff,#58d5af); }
.tracker-progress .tracker-fill.is-half { background:linear-gradient(90deg,#ff9f6b,#ffd76b); }
.tracker-progress .tracker-fill.is-second-half { background:linear-gradient(90deg,#a855f7,#ec4899); }
.tracker-progress .tracker-ticks { display:flex; justify-content:space-between; font-size:12px; color:#d0d5df; margin:8px 0 20px; }
.tracker-progress table { width:100%; border-collapse:collapse; color:#fff; }
.tracker-progress th,.tracker-progress td { padding:12px; text-align:left; border-bottom:1px solid #4b5362; white-space:nowrap; }
.tracker-progress caption { text-align:left; font-size:18px; font-weight:bold; padding:16px 0; color:#fff; }
.tracker-progress .tracker-caption-meta { font-size:14px; font-weight:500; color:#d0d5df; }
.tracker-progress details summary { cursor:pointer; padding:12px 0; font-weight:bold; }
.tracker-progress .tracker-badge { display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:999px; font-size:13px; font-weight:600; border:1px solid transparent; white-space:nowrap; }
.tracker-progress .tracker-badge.is-reached  { background:#1e6b46; border-color:#37d18b; color:#c9ffe4; }
.tracker-progress .tracker-badge.is-on-pace  { background:#1c4f7a; border-color:#54a9ff; color:#d6ecff; }
.tracker-progress .tracker-badge.is-behind   { background:#7a5a12; border-color:#f5c542; color:#fff3cc; }
.tracker-progress .tracker-badge.is-out      { background:#6d2230; border-color:#ff6b81; color:#ffd9de; }
.tracker-progress .tracker-badge.is-neutral  { background:#3a4150; border-color:#78818f; color:#dfe4ec; }
/* faint row accent, optional */
.tracker-progress .tracker-row.is-reached th { box-shadow: inset 3px 0 0 #37d18b; }
.tracker-progress .tracker-row.is-on-pace th { box-shadow: inset 3px 0 0 #54a9ff; }
.tracker-progress .tracker-row.is-behind th  { box-shadow: inset 3px 0 0 #f5c542; }
.tracker-progress .tracker-row.is-out th     { box-shadow: inset 3px 0 0 #ff6b81; }
.tracker-progress .tracker-row.is-neutral th { box-shadow: inset 3px 0 0 #78818f; }
.tracker-progress .tracker-ppg { white-space:normal; min-width:15em; vertical-align:top; }
.tracker-progress .tracker-ppg-value { display:block; font-variant-numeric:tabular-nums; font-weight:600; white-space:nowrap; }
.tracker-progress .tracker-ppg-note { display:block; margin-top:3px; font-size:12px; font-weight:500; line-height:1.35; white-space:normal; opacity:.9; }
.tracker-progress .tracker-ppg.is-reached { color:#7dffc0; background:rgba(55,209,139,.12); }
.tracker-progress .tracker-ppg.is-behind  { color:#ffd76b; background:rgba(245,197,66,.12); }
.tracker-progress .tracker-ppg.is-out     { color:#ff8b9c; background:rgba(255,107,129,.12); }
.tracker-progress .tracker-ppg.is-neutral { color:#dfe4ec; background:rgba(120,129,143,.12); }
.tracker-progress .tracker-legend { display:flex; flex-wrap:wrap; gap:8px; margin:12px 0 0; }
.tracker-progress .tracker-target-tag { display:inline-block; margin-left:6px; padding:2px 8px; border-radius:4px; font-size:10px; font-weight:600; background:#5c6370; color:#dfe4ec; text-transform:uppercase; letter-spacing:.04em; vertical-align:middle; }
.tracker-progress .tracker-target-tag.is-season { background:#3a4f7a; color:#b8d4ff; }
.tracker-progress .tracker-target-tag.is-first-half { background:#7a5a12; color:#ffd76b; }
.tracker-progress .tracker-target-tag.is-second-half { background:#5a2a7a; color:#d4a5ff; }
.tracker-progress .tracker-data-unavailable { padding:20px; text-align:center; background:#2d333f; border-radius:8px; margin:20px 0; }
.tracker-progress .tracker-data-unavailable p { margin:10px 0; color:#d0d5df; }
.tracker-progress .tracker-data-unavailable strong { color:#ff6b81; }
.tracker-progress .tracker-estimate-note { display:inline-block; margin-top:6px; padding:4px 10px; border-radius:6px; background:rgba(245,197,66,.14); border:1px solid #f5c542; color:#fff3cc; font-size:13px; }
</style>

<?php if ($showSeasonTracker): ?>
<section class="panel tracker-progress" aria-label="Season progress and points outlook">
    <div class="tracker-heading">
        <h2>Season Progress</h2>
        <span class="tracker-phase"><?= htmlspecialchars($trackerPhaseBadge) ?></span>
    </div>
    <div class="tracker-metrics">
        <div class="tracker-metric"><span class="tracker-muted">Games played</span><strong><?= $trackerPlayed ?> <small style="font-size:16px">/ <?= $trackerTotalGames ?></small></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Games remaining</span><strong><?= $trackerRemaining ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Points available</span><strong><?= $trackerAvailable ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Current points</span><strong><?= $trackerPoints ?></strong></div>
    </div>
    <div class="tracker-bar" role="progressbar" aria-label="Season games completed" aria-valuemin="0" aria-valuemax="<?= $trackerTotalGames ?>" aria-valuenow="<?= min($trackerPlayed, $trackerTotalGames) ?>" aria-valuetext="<?= $trackerPlayed ?> of <?= $trackerTotalGames ?> games played">
        <div class="tracker-fill" style="width:<?= $trackerPercent ?>%"></div>
        <span style="position:absolute;left:<?= min(100, $halfway_point / max(1, $trackerTotalGames) * 100) ?>%;top:0;bottom:0;border-left:2px solid white" aria-hidden="true"></span>
    </div>
    <div class="tracker-ticks"><span>Start · 0</span><span>Halfway · <?= $halfway_point ?></span><span>Finish · <?= $trackerTotalGames ?></span></div>
    <div class="tracker-metrics">
        <div class="tracker-metric"><span class="tracker-muted">Points per game</span><strong><?= $trackerPace === null ? '—' : number_format($trackerPace, 2) ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted"><?= $trackerRemaining === 0 ? 'Final points' : 'Projected finish' ?></span><strong><?= $trackerProjection === null ? '—' : number_format($trackerProjection, 1) ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Maximum possible points</span><strong><?= $trackerMaxPoints ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Maximum achievable</span><strong><?= $trackerMaxAchievable ?></strong></div>
    </div>
    <p class="tracker-muted">Based on the selected table view. Projection uses current points per game, bounded by possible remaining results; future results and deductions can change it. Remaining points use the highest available result score (<?= $trackerWinPoints ?> points per game).</p>
    <details open>
        <summary>Points target planner</summary>
        <div style="overflow-x:auto" tabindex="0" role="region" aria-label="Points targets">
            <table>
                <caption>What is needed from the remaining <?= $trackerRemaining ?> games?<?php if ($trackerSeasonMaxPoints > 0): ?> <span class="tracker-caption-meta"><?= $trackerLeagueName ? htmlspecialchars($trackerLeagueName) . ' · ' : '' ?>season max <?= $trackerSeasonMaxPoints ?> pts</span><?php endif; ?></caption>
                <thead><tr><th scope="col">Target</th><th scope="col">Points needed</th><th scope="col">Required PPG</th><th scope="col">Outlook</th></tr></thead>
                <tbody>
                <?php
                $trackerOutlookStyles = [
                    'Target reached'      => ['class' => 'is-reached', 'icon' => '✓'],
                    'On current pace'     => ['class' => 'is-on-pace', 'icon' => '▲'],
                    'Higher pace needed'  => ['class' => 'is-behind',  'icon' => '▼'],
                    'Out of reach'        => ['class' => 'is-out',     'icon' => '✕'],
                    'Not reached'         => ['class' => 'is-out',     'icon' => '✕'],
                    'No games played yet' => ['class' => 'is-neutral', 'icon' => '•'],
                ];
                ?>

                <?php foreach ($trackerMilestones as $trackerTarget):
                    $trackerNeeded    = max(0, $trackerTarget - $trackerPoints);
                    $trackerReachable = $trackerNeeded <= $trackerAvailable;
                    
                    $trackerHasSeasonTag = isset($trackerSeasonTargets[$trackerTarget]);
                    $trackerSeasonTagLabel = $trackerHasSeasonTag ? $trackerSeasonTargets[$trackerTarget] : null;
                    
                    $trackerOutlook   = $trackerNeeded === 0
                        ? 'Target reached'
                        : (!$trackerReachable
                            ? ($trackerRemaining === 0 ? 'Not reached' : 'Out of reach')
                            : ($trackerPace === null
                                ? 'No games played yet'
                                : ($trackerProjection >= $trackerTarget ? 'On current pace' : 'Higher pace needed')));
                    $trackerStyle = $trackerOutlookStyles[$trackerOutlook] ?? ['class' => 'is-neutral', 'icon' => '•'];

                    // Required points-per-game, its tone, and the full explanatory note.
                    $trackerRequiredPpg = null;
                    if ($trackerNeeded === 0) {
                        $trackerPpgClass = 'is-reached';
                        $trackerPpgNote  = 'Target already reached';
                    } elseif (!$trackerReachable || $trackerRemaining === 0) {
                        $trackerPpgClass = 'is-out';
                        $trackerPpgNote  = $trackerRemaining === 0
                            ? 'Season finished, target not reached'
                            : 'Not achievable from the remaining games';
                    } else {
                        $trackerRequiredPpg = $trackerNeeded / $trackerRemaining;
                        if ($trackerPace === null) {
                            $trackerPpgClass = 'is-neutral';
                            $trackerPpgNote  = 'No games played yet';
                        } elseif ($trackerRequiredPpg <= $trackerPace) {
                            $trackerPpgClass = 'is-reached';
                            $trackerPpgNote  = 'At or below current ' . number_format($trackerPace, 2) . ' points per game';
                        } elseif ($trackerRequiredPpg <= $trackerPace * 1.25) {
                            $trackerPpgClass = 'is-behind';
                            $trackerPpgNote  = 'Slightly above current ' . number_format($trackerPace, 2) . ' points per game';
                        } else {
                            $trackerPpgClass = 'is-out';
                            $trackerPpgNote  = 'Well above current ' . number_format($trackerPace, 2) . ' points per game';
                        }
                    }
                ?>
                    <tr class="tracker-row <?= $trackerStyle['class'] ?>">
                        <th scope="row">
                            <?= $trackerTarget ?> pts
                            <?php if ($trackerSeasonTagLabel): ?>
                                <span class="tracker-target-tag is-season"><?= htmlspecialchars($trackerSeasonTagLabel) ?></span>
                            <?php endif; ?>
                        </th>
                        <td><?= $trackerNeeded ?></td>
                        <td class="tracker-ppg <?= $trackerPpgClass ?>">
                            <span class="tracker-ppg-value"><?= $trackerRequiredPpg === null ? ($trackerNeeded === 0 ? '0.00' : '—') : number_format($trackerRequiredPpg, 2) ?></span>
                            <span class="tracker-ppg-note"><?= htmlspecialchars($trackerPpgNote) ?></span>
                        </td>
                        <td><span class="tracker-badge <?= $trackerStyle['class'] ?>"><span aria-hidden="true"><?= $trackerStyle['icon'] ?></span><?= $trackerOutlook ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="tracker-muted tracker-legend">
                <span class="tracker-badge is-reached">✓ Reached</span>
                <span class="tracker-badge is-on-pace">▲ On pace</span>
                <span class="tracker-badge is-behind">▼ Behind pace</span>
                <span class="tracker-badge is-out">✕ Unreachable</span>
            </p>
        </div>
        <p class="tracker-muted">Points milestones are planning targets. They do not guarantee safety, promotion or qualification.</p>
    </details>
</section>
<?php endif; ?>

<?php if ($showFirstHalfTracker): ?>
<section class="panel tracker-progress" aria-label="First half progress and points outlook">
    <div class="tracker-heading">
        <h2>First Half Progress</h2>
        <span class="tracker-phase"><?= htmlspecialchars($trackerHalfPhaseBadge) ?></span>
    </div>
    <div class="tracker-metrics">
        <div class="tracker-metric"><span class="tracker-muted">Games played in 1st half</span><strong><?= $trackerHalfPlayed ?> <small style="font-size:16px">/ <?= $halfway_point ?></small></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Games remaining in 1st half</span><strong><?= $trackerHalfRemaining ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Points available in 1st half</span><strong><?= $trackerHalfAvailable ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Points in 1st half</span><strong><?= $trackerHalfPoints ?></strong></div>
    </div>
    <div class="tracker-bar" role="progressbar" aria-label="Games played to halfway" aria-valuemin="0" aria-valuemax="<?= $halfway_point ?>" aria-valuenow="<?= $trackerHalfPlayed ?>" aria-valuetext="<?= $trackerHalfPlayed ?> of <?= $halfway_point ?> games played to halfway">
        <div class="tracker-fill is-half" style="width:<?= $trackerHalfPercent ?>%"></div>
    </div>
    <div class="tracker-ticks"><span>Start · 0</span><span>Halfway · <?= $halfway_point ?></span></div>
    <div class="tracker-metrics">
        <div class="tracker-metric"><span class="tracker-muted">Points per game in 1st half</span><strong><?= $trackerHalfPlayed > 0 ? number_format($trackerHalfPoints / $trackerHalfPlayed, 2) : '—' ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted"><?= $trackerHalfReached ? 'Final 1st half points' : 'Projected 1st half' ?></span><strong><?= $trackerHalfProjection === null ? '—' : number_format($trackerHalfProjection, 1) ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Maximum possible points</span><strong><?= $trackerHalfMaxPoints ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Maximum achievable</span><strong><?= $trackerHalfMaxAchievable ?></strong></div>
    </div>
    <p class="tracker-muted">First half progress from game 1 to <?= $halfway_point ?>. <?php if($trackerHalfReached): ?>Points shown are actual points earned in the first half.<?php else: ?>Points shown are current season total (first half not yet complete).<?php endif; ?> Remaining points use the highest available result score (<?= $trackerWinPoints ?> points per game).</p>
    <details open>
        <summary>First half target planner</summary>
        <div style="overflow-x:auto" tabindex="0" role="region" aria-label="First half points targets">
            <table>
                <caption>What is needed from the remaining <?= $trackerHalfRemaining ?> games in the first half?<?php if ($trackerHalfMaxPoints > 0): ?> <span class="tracker-caption-meta"><?= $trackerLeagueName ? htmlspecialchars($trackerLeagueName) . ' · ' : '' ?>1st half max <?= $trackerHalfMaxPoints ?> pts</span><?php endif; ?></caption>
                <thead><tr><th scope="col">Target</th><th scope="col">Points needed</th><th scope="col">Required PPG</th><th scope="col">Outlook</th></tr></thead>
                <tbody>
                <?php foreach ($trackerHalfMilestones as $trackerTarget):
                    $trackerNeeded    = max(0, $trackerTarget - $trackerHalfPoints);
                    $trackerReachable = $trackerNeeded <= $trackerHalfAvailable;
                    
                    $trackerHasFirstHalfTag = isset($trackerFirstHalfTargets[$trackerTarget]);
                    $trackerFirstHalfTagLabel = $trackerHasFirstHalfTag ? $trackerFirstHalfTargets[$trackerTarget] : null;
                    
                    $trackerOutlook   = $trackerNeeded === 0
                        ? 'Target reached'
                        : (!$trackerReachable
                            ? ($trackerHalfReached ? 'Not reached' : 'Out of reach')
                            : ($trackerPace === null
                                ? 'No games played yet'
                                : ($trackerHalfProjection >= $trackerTarget ? 'On current pace' : 'Higher pace needed')));
                    $trackerStyle = $trackerOutlookStyles[$trackerOutlook] ?? ['class' => 'is-neutral', 'icon' => '•'];

                    $trackerRequiredPpg = null;
                    if ($trackerNeeded === 0) {
                        $trackerPpgClass = 'is-reached';
                        $trackerPpgNote  = 'Target already reached';
                    } elseif (!$trackerReachable || $trackerHalfRemaining === 0) {
                        $trackerPpgClass = 'is-out';
                        $trackerPpgNote  = $trackerHalfRemaining === 0
                            ? 'First half finished, target not met'
                            : 'Not achievable from the remaining games in first half';
                    } else {
                        $trackerRequiredPpg = $trackerNeeded / $trackerHalfRemaining;
                        if ($trackerPace === null) {
                            $trackerPpgClass = 'is-neutral';
                            $trackerPpgNote  = 'No games played yet';
                        } elseif ($trackerRequiredPpg <= $trackerPace) {
                            $trackerPpgClass = 'is-reached';
                            $trackerPpgNote  = 'At or below current ' . number_format($trackerPace, 2) . ' points per game';
                        } elseif ($trackerRequiredPpg <= $trackerPace * 1.25) {
                            $trackerPpgClass = 'is-behind';
                            $trackerPpgNote  = 'Slightly above current ' . number_format($trackerPace, 2) . ' points per game';
                        } else {
                            $trackerPpgClass = 'is-out';
                            $trackerPpgNote  = 'Well above current ' . number_format($trackerPace, 2) . ' points per game';
                        }
                    }
                ?>
                    <tr class="tracker-row <?= $trackerStyle['class'] ?>">
                        <th scope="row">
                            <?= $trackerTarget ?> pts
                            <?php if ($trackerFirstHalfTagLabel): ?>
                                <span class="tracker-target-tag is-first-half"><?= htmlspecialchars($trackerFirstHalfTagLabel) ?></span>
                            <?php endif; ?>
                        </th>
                        <td><?= $trackerNeeded ?></td>
                        <td class="tracker-ppg <?= $trackerPpgClass ?>">
                            <span class="tracker-ppg-value"><?= $trackerRequiredPpg === null ? ($trackerNeeded === 0 ? '0.00' : '—') : number_format($trackerRequiredPpg, 2) ?></span>
                            <span class="tracker-ppg-note"><?= htmlspecialchars($trackerPpgNote) ?></span>
                        </td>
                        <td><span class="tracker-badge <?= $trackerStyle['class'] ?>"><span aria-hidden="true"><?= $trackerStyle['icon'] ?></span><?= $trackerOutlook ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="tracker-muted tracker-legend">
                <span class="tracker-badge is-reached">✓ Reached</span>
                <span class="tracker-badge is-on-pace">▲ On pace</span>
                <span class="tracker-badge is-behind">▼ Behind pace</span>
                <span class="tracker-badge is-out">✕ Unreachable</span>
            </p>
        </div>
        <p class="tracker-muted">First half targets are planning aids only. They do not guarantee safety, promotion or qualification.</p>
    </details>
</section>
<?php endif; ?>

<?php if ($showSecondHalfTracker): ?>
<section class="panel tracker-progress" aria-label="Second half progress and points outlook">
    <div class="tracker-heading">
        <h2>Second Half Progress</h2>
        <span class="tracker-phase"><?= htmlspecialchars($trackerSecondHalfPhaseBadge) ?></span>
    </div>
    <div class="tracker-metrics">
        <div class="tracker-metric"><span class="tracker-muted">Games played in 2nd half</span><strong><?= $trackerSecondHalfPlayed ?> <small style="font-size:16px">/ <?= $trackerSecondHalfTotalGames ?></small></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Games remaining in 2nd half</span><strong><?= $trackerSecondHalfRemaining ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Points available in 2nd half</span><strong><?= $trackerSecondHalfAvailable ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Points in 2nd half</span><strong><?= $trackerSecondHalfPoints ?></strong></div>
    </div>
    <div class="tracker-bar" role="progressbar" aria-label="Games played in second half" aria-valuemin="0" aria-valuemax="<?= $trackerSecondHalfTotalGames ?>" aria-valuenow="<?= $trackerSecondHalfPlayed ?>" aria-valuetext="<?= $trackerSecondHalfPlayed ?> of <?= $trackerSecondHalfTotalGames ?> games played in second half">
        <div class="tracker-fill is-second-half" style="width:<?= $trackerSecondHalfPercent ?>%"></div>
    </div>
    <div class="tracker-ticks"><span>Halfway · <?= $halfway_point ?></span><span>Finish · <?= $trackerTotalGames ?></span></div>
    <div class="tracker-metrics">
        <div class="tracker-metric"><span class="tracker-muted">Points per game in 2nd half</span><strong><?= $trackerSecondHalfPlayed > 0 ? number_format($trackerSecondHalfPoints / $trackerSecondHalfPlayed, 2) : '—' ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted"><?= $trackerSecondHalfRemaining === 0 ? 'Final 2nd half points' : 'Projected 2nd half' ?></span><strong><?= $trackerSecondHalfProjection === null ? '—' : number_format($trackerSecondHalfProjection, 1) ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Maximum possible points</span><strong><?= $trackerSecondHalfMaxPoints ?></strong></div>
        <div class="tracker-metric"><span class="tracker-muted">Maximum achievable</span><strong><?= $trackerSecondHalfMaxAchievable ?></strong></div>
    </div>
    <p class="tracker-muted">Second half progress from game <?= $halfway_point + 1 ?> to <?= $trackerTotalGames ?>. <?php if($trackerSecondHalfReached): ?>Points shown are actual points earned in the second half.<?php else: ?>Second half not yet started.<?php endif; ?> Remaining points use the highest available result score (<?= $trackerWinPoints ?> points per game).</p>
    <details open>
        <summary>Second half target planner</summary>
        <div style="overflow-x:auto" tabindex="0" role="region" aria-label="Second half points targets">
            <table>
                <caption>What is needed from the remaining <?= $trackerSecondHalfRemaining ?> games in the second half?<?php if ($trackerSecondHalfMaxPoints > 0): ?> <span class="tracker-caption-meta"><?= $trackerLeagueName ? htmlspecialchars($trackerLeagueName) . ' · ' : '' ?>2nd half max <?= $trackerSecondHalfMaxPoints ?> pts</span><?php endif; ?></caption>
                <thead><tr><th scope="col">Target</th><th scope="col">Points needed</th><th scope="col">Required PPG</th><th scope="col">Outlook</th></tr></thead>
                <tbody>
                <?php foreach ($trackerSecondHalfMilestones as $trackerTarget):
                    $trackerNeeded    = max(0, $trackerTarget - $trackerSecondHalfPoints);
                    $trackerReachable = $trackerNeeded <= $trackerSecondHalfAvailable;
                    
                    $trackerHasSecondHalfTag = isset($trackerSecondHalfTargets[$trackerTarget]);
                    $trackerSecondHalfTagLabel = $trackerHasSecondHalfTag ? $trackerSecondHalfTargets[$trackerTarget] : null;
                    
                    $trackerOutlook   = $trackerNeeded === 0
                        ? 'Target reached'
                        : (!$trackerReachable
                            ? ($trackerSecondHalfRemaining === 0 ? 'Not reached' : 'Out of reach')
                            : ($trackerSecondHalfPlayed === 0
                                ? 'No games played yet'
                                : ($trackerSecondHalfProjection >= $trackerTarget ? 'On current pace' : 'Higher pace needed')));
                    $trackerStyle = $trackerOutlookStyles[$trackerOutlook] ?? ['class' => 'is-neutral', 'icon' => '•'];

                    $trackerRequiredPpg = null;
                    if ($trackerNeeded === 0) {
                        $trackerPpgClass = 'is-reached';
                        $trackerPpgNote  = 'Target already reached';
                    } elseif (!$trackerReachable || $trackerSecondHalfRemaining === 0) {
                        $trackerPpgClass = 'is-out';
                        $trackerPpgNote  = $trackerSecondHalfRemaining === 0
                            ? 'Second half finished, target not reached'
                            : 'Not achievable from the remaining games in second half';
                    } else {
                        $trackerRequiredPpg = $trackerNeeded / $trackerSecondHalfRemaining;
                        $trackerSecondHalfPace = $trackerSecondHalfPlayed > 0 ? $trackerSecondHalfPoints / $trackerSecondHalfPlayed : null;
                        if ($trackerSecondHalfPace === null) {
                            $trackerPpgClass = 'is-neutral';
                            $trackerPpgNote  = 'No games played in second half yet';
                        } elseif ($trackerRequiredPpg <= $trackerSecondHalfPace) {
                            $trackerPpgClass = 'is-reached';
                            $trackerPpgNote  = 'At or below current ' . number_format($trackerSecondHalfPace, 2) . ' points per game in second half';
                        } elseif ($trackerRequiredPpg <= $trackerSecondHalfPace * 1.25) {
                            $trackerPpgClass = 'is-behind';
                            $trackerPpgNote  = 'Slightly above current ' . number_format($trackerSecondHalfPace, 2) . ' points per game in second half';
                        } else {
                            $trackerPpgClass = 'is-out';
                            $trackerPpgNote  = 'Well above current ' . number_format($trackerSecondHalfPace, 2) . ' points per game in second half';
                        }
                    }
                ?>
                    <tr class="tracker-row <?= $trackerStyle['class'] ?>">
                        <th scope="row">
                            <?= $trackerTarget ?> pts
                            <?php if ($trackerSecondHalfTagLabel): ?>
                                <span class="tracker-target-tag is-second-half"><?= htmlspecialchars($trackerSecondHalfTagLabel) ?></span>
                            <?php endif; ?>
                        </th>
                        <td><?= $trackerNeeded ?></td>
                        <td class="tracker-ppg <?= $trackerPpgClass ?>">
                            <span class="tracker-ppg-value"><?= $trackerRequiredPpg === null ? ($trackerNeeded === 0 ? '0.00' : '—') : number_format($trackerRequiredPpg, 2) ?></span>
                            <span class="tracker-ppg-note"><?= htmlspecialchars($trackerPpgNote) ?></span>
                        </td>
                        <td><span class="tracker-badge <?= $trackerStyle['class'] ?>"><span aria-hidden="true"><?= $trackerStyle['icon'] ?></span><?= $trackerOutlook ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="tracker-muted tracker-legend">
                <span class="tracker-badge is-reached">✓ Reached</span>
                <span class="tracker-badge is-on-pace">▲ On pace</span>
                <span class="tracker-badge is-behind">▼ Behind pace</span>
                <span class="tracker-badge is-out">✕ Unreachable</span>
            </p>
        </div>
        <p class="tracker-muted">Second half targets are planning aids only. They do not guarantee safety, promotion or qualification.</p>
    </details>
</section>
<?php endif; ?>

<?php if (!$showSeasonTracker && !$showFirstHalfTracker && !$showSecondHalfTracker): ?>
<section class="panel tracker-progress" aria-label="Data unavailable">
    <div class="tracker-data-unavailable">
        <h2>Football data is temporarily unavailable</h2>
        <p>The dashboard could not read this view. Please try again later or ask an administrator to check the database configuration.</p>
        <p><strong>This appears if viewing matchweek 19 or later</strong> when the database view is not accessible.</p>
        <p>Current status: 
            <br>• Season tracker: <?= $showSeasonTracker ? 'Available' : 'Unavailable' ?>
            <br>• First half tracker: <?= $showFirstHalfTracker ? 'Available' : 'Unavailable' ?>
            <br>• Second half tracker: <?= $showSecondHalfTracker ? 'Available' : 'Unavailable' ?>
        </p>
    </div>
</section>
<?php endif; ?>