<?php
/** Renders played/remaining games and points progress from the selected standings snapshot. */
// Uses the selected table snapshot, never a separate live-data query.

// ---- Inputs ---------------------------------------------------------------
$trackerPlayed = max(0, (int)($games_played ?? ($team['played'] ?? 0)));
$trackerTotalGames = (int)($trackerTotalGames ?? 0);

$halfway_point = (int)($halfway_point ?? 0);
if ($halfway_point <= 0 && $trackerTotalGames > 0) {
    $halfway_point = (int)ceil($trackerTotalGames / 2);
}
if ($trackerTotalGames <= 0 && $halfway_point > 0) {
    $trackerTotalGames = (int)$halfway_point * 2;
}

$trackerRemaining = max(0, $trackerTotalGames - $trackerPlayed);
$trackerPoints = (int)($team['points'] ?? 0);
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

$trackerBaseMilestones = [5, 10, 15, 19, 20, 23, 25, 30, 35, (int)($full_season_safety_target ?? 0), (int)($extended_season_safety_target ?? 0), (int)($guaranteed_season_safety_target ?? 0), (int)($mathematical_season_safety_target ?? 0), (int)($top_half_season_safety_target ?? 0), 55, (int)($european_season_safety_target ?? 0), 65, (int)($title_season_safety_target ?? 0), 75, 80, 85, 90, 95, 100, 105, 110];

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
$trackerHalfMaxPoints = $halfway_point * $trackerWinPoints;
$trackerHalfAvailable = $trackerHalfRemaining * $trackerWinPoints;
$trackerHalfReached   = $trackerPlayed >= $halfway_point;
$trackerHalfPercent   = min(100, max(0, $trackerPlayed / max(1, $halfway_point) * 100));

// ---- First-half points lookup ---------------------------------------------
// team_halfway_points schema (confirmed from sqlite_master):
//   competition_code TEXT NOT NULL
//   season_label     TEXT NOT NULL
//   team_name        TEXT NOT NULL
//   points           INTEGER NOT NULL
//   snapshot_date    TEXT
//   matchweek        INTEGER
//   source_updated_at INTEGER
//   PRIMARY KEY (competition_code, season_label, team_name)
//
// The view has not been passing $competition_code / $season_label, so the old
// query bound NULLs, matched no rows, and (int)$halfway_data['points'] silently
// became 0 (1st half 0, 2nd half = full season total). Below we find the
// competition/season context from whatever the including page actually has in
// scope (or the query string), then choose the row for this team.
$trackerCandidateRows = [];
$trackerSeasonHint = null;
$trackerCompetitionHint = null;
$trackerBestRow = null;
$trackerKnownComps = [];
$trackerKnownSeasons = [];
$trackerHalfEstimated = false;

if ($trackerPlayed <= $halfway_point) {
    // All games played so far ARE first-half games.
    $trackerHalfPoints = $trackerPoints;
} else {
    if (!function_exists('tracker_norm_season')) {
        function tracker_norm_season($value) {
            $value = trim((string)$value);
            if ($value === '') return '';
            if (preg_match('/^(\d{4})\s*[\-\/]\s*(\d{4})$/', $value, $m)) return $m[1] . '-' . $m[2];
            if (preg_match('/^(\d{4})\s*[\-\/]\s*(\d{2})$/', $value, $m)) return $m[1] . '-' . substr($m[1], 0, 2) . $m[2];
            if (preg_match('/^(\d{4})$/', $value, $m)) return $m[1];
            return strtolower($value);
        }
    }
    if (!function_exists('tracker_comp_alias')) {
        function tracker_comp_alias($value, array $knownCodes = []) {
            $value = trim((string)$value);
            if ($value === '') return null;
            foreach ($knownCodes as $code) {
                if (strcasecmp($value, $code) === 0) return $code;
            }
            $key = strtolower(preg_replace('/[^a-z0-9]+/i', '', $value));
            $map = [
                'premierleague' => 'PL', 'premier' => 'PL', 'epl' => 'PL',
                'championship' => 'ELC', 'eflchampionship' => 'ELC',
                'leagueone' => 'L1', 'league1' => 'L1',
                'leaguetwo' => 'L2', 'league2' => 'L2',
                'nationalleague' => 'NL', 'conference' => 'NL',
            ];
            if (!isset($map[$key])) return null;
            $candidate = $map[$key];
            foreach ($knownCodes as $code) {
                if (strcasecmp($candidate, $code) === 0) return $code;
            }
            return $candidate;
        }
    }

    $trackerTeamName = isset($team['team_name']) ? trim((string)$team['team_name'])
                     : (isset($team['name']) ? trim((string)$team['name']) : null);

    // Open the real database. The includes file sits one level below the root,
    // so anchor on __DIR__ instead of a bare relative filename (a wrong working
    // directory makes SQLite create an empty DB and every query silently fail).
    $trackerDb = null;
    $trackerOwnDb = false;
    $trackerDbCandidates = [
        __DIR__ . '/../football-stats.sqlite3',
        dirname(__DIR__) . '/football-stats.sqlite3',
        __DIR__ . '/football-stats.sqlite3',
        (($_SERVER['DOCUMENT_ROOT'] ?? '') !== '' ? rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/football-stats.sqlite3' : ''),
        (($_SERVER['DOCUMENT_ROOT'] ?? '') !== '' ? rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/football-stats/football-stats.sqlite3' : ''),
        '/var/www/html/football-stats/football-stats.sqlite3',
        'football-stats.sqlite3',
    ];
    foreach ($trackerDbCandidates as $trackerDbPath) {
        if ($trackerDbPath !== '' && is_file($trackerDbPath) && is_readable($trackerDbPath) && filesize($trackerDbPath) > 0) {
            try {
                $trackerDb = new SQLite3($trackerDbPath, SQLITE3_OPEN_READONLY);
                $trackerOwnDb = true;
            } catch (Throwable $trackerDbErr) {
                $trackerDb = null;
            }
            if ($trackerDb) break;
        }
    }

    if ($trackerDb) {
        // Known values, used to recognise season/competition variables held in
        // scope under a different name by the including page.
        $trackerRes = @$trackerDb->query("SELECT DISTINCT competition_code FROM team_halfway_points");
        while ($trackerRes && ($trackerRow = $trackerRes->fetchArray(SQLITE3_NUM))) {
            $trackerKnownComps[] = (string)$trackerRow[0];
        }
        if ($trackerRes) $trackerRes->finalize();

        $trackerRes = @$trackerDb->query("SELECT DISTINCT season_label FROM team_halfway_points");
        while ($trackerRes && ($trackerRow = $trackerRes->fetchArray(SQLITE3_NUM))) {
            $trackerKnownSeasons[] = (string)$trackerRow[0];
        }
        if ($trackerRes) $trackerRes->finalize();

        if ($trackerTeamName !== null && $trackerTeamName !== '') {
            $trackerSeenKeys = [];
            $trackerAddRow = function (array $row) use (&$trackerCandidateRows, &$trackerSeenKeys) {
                $key = ($row['competition_code'] ?? '') . '|' . ($row['season_label'] ?? '') . '|' . strtolower((string)($row['team_name'] ?? ''));
                if (isset($trackerSeenKeys[$key])) return;
                $trackerSeenKeys[$key] = true;
                $trackerCandidateRows[] = $row;
            };

            // Exact (case-insensitive) team name match.
            $trackerStmt = $trackerDb->prepare(
                "SELECT competition_code, season_label, team_name, points, matchweek, snapshot_date, source_updated_at
                   FROM team_halfway_points
                  WHERE team_name = :team COLLATE NOCASE"
            );
            if ($trackerStmt) {
                $trackerStmt->bindValue(':team', $trackerTeamName, SQLITE3_TEXT);
                $trackerRes = $trackerStmt->execute();
                while ($trackerRes && ($trackerRow = $trackerRes->fetchArray(SQLITE3_ASSOC))) {
                    $trackerAddRow($trackerRow);
                }
                $trackerStmt->close();
            }

            // Also pull prefix matches so "Leeds" and "Leeds United" style name
            // variants are both considered.
            $trackerParts = preg_split('/\s+/', $trackerTeamName);
            $trackerPrefix = trim($trackerParts[0] ?? '');
            if ($trackerPrefix !== '') {
                $trackerStmt = $trackerDb->prepare(
                    "SELECT competition_code, season_label, team_name, points, matchweek, snapshot_date, source_updated_at
                       FROM team_halfway_points
                      WHERE team_name LIKE :team"
                );
                if ($trackerStmt) {
                    $trackerStmt->bindValue(':team', $trackerPrefix . '%', SQLITE3_TEXT);
                    $trackerRes = $trackerStmt->execute();
                    while ($trackerRes && ($trackerRow = $trackerRes->fetchArray(SQLITE3_ASSOC))) {
                        $trackerAddRow($trackerRow);
                    }
                    $trackerStmt->close();
                }
            }
        }
    }

    // Find the season/competition the including page is actually showing.
    $trackerSeasonCheck = function ($value) use (&$trackerSeasonHint, $trackerKnownSeasons) {
        if ($trackerSeasonHint !== null || !is_scalar($value)) return;
        $candidate = tracker_norm_season($value);
        if ($candidate === '') return;
        foreach ($trackerKnownSeasons as $label) {
            if ($candidate === tracker_norm_season($label)) { $trackerSeasonHint = $label; return; }
        }
    };
    $trackerCompCheck = function ($value) use (&$trackerCompetitionHint, $trackerKnownComps) {
        if ($trackerCompetitionHint !== null || !is_scalar($value)) return;
        $alias = tracker_comp_alias($value, $trackerKnownComps);
        if ($alias !== null) $trackerCompetitionHint = $alias;
    };

    $trackerScope = get_defined_vars();
    foreach ($trackerScope as $trackerScopeName => $trackerScopeValue) {
        $trackerScopeNameLower = strtolower((string)$trackerScopeName);
        if (strpos($trackerScopeNameLower, 'tracker') === 0) continue;
        if (in_array($trackerScopeName, ['GLOBALS', '_SERVER', '_ENV', '_COOKIE', '_FILES', '_SESSION', '_POST', 'argv', 'argc'], true)) continue;

        if (is_array($trackerScopeValue)) {
            if (!in_array($trackerScopeName, ['_GET', '_REQUEST', 'team', 'selected_team', 'team_row'], true)
                && !preg_match('/(competition|league|season|team)/i', $trackerScopeName)) {
                continue;
            }
            foreach ($trackerScopeValue as $trackerKey => $trackerValue) {
                if (!is_scalar($trackerValue)) continue;
                $trackerKeyLower = strtolower((string)$trackerKey);
                if (strpos($trackerKeyLower, 'season') !== false) $trackerSeasonCheck($trackerValue);
                if (preg_match('/(competition|league|comp|division)/', $trackerKeyLower)) $trackerCompCheck($trackerValue);
                if (preg_match('/season/i', $trackerScopeNameLower)) $trackerSeasonCheck($trackerValue);
                if (preg_match('/(competition|league)/i', $trackerScopeNameLower)) $trackerCompCheck($trackerValue);
            }
            continue;
        }

        if (!is_scalar($trackerScopeValue)) continue;
        $trackerScopeString = trim((string)$trackerScopeValue);
        if ($trackerScopeString === '') continue;

        // Exact value match regardless of the variable's name.
        $trackerSeasonCheck($trackerScopeString);
        $trackerCompCheck($trackerScopeString);

        // Name-guided matches (e.g. $league = 'Premier League').
        if (strpos($trackerScopeNameLower, 'season') !== false) $trackerSeasonCheck($trackerScopeString);
        if (preg_match('/(competition|league|comp|division)/', $trackerScopeNameLower)) $trackerCompCheck($trackerScopeString);
    }

    // Score every candidate row: season breaks ties first, then competition,
    // then the halfway matchweek, then whether the points are plausible.
    $trackerBestScore = -1;
    $trackerBestDate = '';
    $trackerBestUpdated = -1;
    foreach ($trackerCandidateRows as $trackerRow) {
        $trackerScore = 0;

        $trackerRowSeasonNorm = tracker_norm_season($trackerRow['season_label'] ?? '');
        if ($trackerSeasonHint !== null && $trackerRowSeasonNorm === $trackerSeasonHint) {
            $trackerScore += 1000000;
        }
        if ($trackerCompetitionHint !== null && strcasecmp((string)($trackerRow['competition_code'] ?? ''), $trackerCompetitionHint) === 0) {
            $trackerScore += 100000;
        }
        if ($halfway_point > 0 && isset($trackerRow['matchweek']) && $trackerRow['matchweek'] !== null && $trackerRow['matchweek'] !== '') {
            $trackerScore += ((int)$trackerRow['matchweek'] === (int)$halfway_point) ? 10000 : -10000;
        }
        if ((int)($trackerRow['points'] ?? 0) <= $trackerPoints) {
            $trackerScore += 1000;
        }

        $trackerDate = (string)($trackerRow['snapshot_date'] ?? '');
        $trackerUpdated = (int)($trackerRow['source_updated_at'] ?? 0);

        if ($trackerScore > $trackerBestScore
            || ($trackerScore === $trackerBestScore && (
                $trackerDate > $trackerBestDate
                || ($trackerDate === $trackerBestDate && $trackerUpdated > $trackerBestUpdated)
            ))) {
            $trackerBestScore = $trackerScore;
            $trackerBestDate = $trackerDate;
            $trackerBestUpdated = $trackerUpdated;
            $trackerBestRow = $trackerRow;
        }
    }

    if ($trackerBestRow !== null) {
        // Never borrow another season's row if the page told us the season.
        if ($trackerSeasonHint !== null
            && tracker_norm_season($trackerBestRow['season_label'] ?? '') !== $trackerSeasonHint) {
            $trackerBestRow = null;
        }
        // Never borrow another competition's snapshot.
        if ($trackerBestRow !== null && $trackerCompetitionHint !== null
            && strcasecmp((string)($trackerBestRow['competition_code'] ?? ''), $trackerCompetitionHint) !== 0) {
            $trackerBestRow = null;
        }
        // A halfway record with a different matchweek is for a different format.
        if ($trackerBestRow !== null && $halfway_point > 0
            && isset($trackerBestRow['matchweek']) && $trackerBestRow['matchweek'] !== null && $trackerBestRow['matchweek'] !== ''
            && (int)$trackerBestRow['matchweek'] !== (int)$halfway_point) {
            $trackerBestRow = null;
        }
    }

    if ($trackerBestRow !== null) {
        $trackerHalfPoints = max(0, min($trackerPoints, (int)$trackerBestRow['points']));
    }

    if ($trackerOwnDb && $trackerDb) {
        $trackerDb->close();
    }
}

if ($trackerHalfPoints === null) {
    // No halfway record matched; estimate from season pace and flag it.
    $trackerHalfEstimated = true;
    $trackerHalfPoints = $trackerPace === null ? 0 : (int)round($trackerPace * $halfway_point);
    $trackerHalfPoints = max(0, min($trackerHalfMaxPoints, $trackerHalfPoints));
}
$trackerHalfPoints = max(0, min($trackerPoints, (int)$trackerHalfPoints));

$trackerHalfPace = $trackerHalfPlayed > 0 ? $trackerHalfPoints / $trackerHalfPlayed : null;
$trackerHalfProjection = $trackerHalfPace === null ? null : min($trackerHalfMaxPoints, $trackerHalfPoints + $trackerHalfPace * $trackerHalfRemaining);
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
$trackerSecondHalfTotalGames = max(0, $trackerTotalGames - $halfway_point);
$trackerSecondHalfPlayed = max(0, min($trackerSecondHalfTotalGames, $trackerPlayed - $halfway_point));
$trackerSecondHalfRemaining = max(0, $trackerSecondHalfTotalGames - $trackerSecondHalfPlayed);
$trackerSecondHalfMaxPoints = $trackerSecondHalfTotalGames * $trackerWinPoints;
$trackerSecondHalfAvailable = $trackerSecondHalfRemaining * $trackerWinPoints;

// Derived from the first-half figure so the two can never contradict each other.
$trackerSecondHalfPoints = max(0, $trackerPoints - $trackerHalfPoints);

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

// Second half milestones: same base list, capped at second half maximum.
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

// Check if we have valid data to display trackers.
$showSeasonTracker = true;
$showFirstHalfTracker = $trackerHalfPlayed > 0 || $trackerHalfRemaining > 0;
$showSecondHalfTracker = $trackerSecondHalfPlayed > 0 || $trackerSecondHalfRemaining > 0;

if (!empty($_GET['tracker_debug'])) {
    echo '<pre style="white-space:pre-wrap;color:#d0d5df;background:#222732;padding:12px;border-radius:8px">';
    echo 'team           = ' . var_export($team['team_name'] ?? null, true) . "\n";
    echo 'comp hint      = ' . var_export($trackerCompetitionHint, true) . "\n";
    echo 'season hint    = ' . var_export($trackerSeasonHint, true) . "\n";
    echo 'candidate rows = ' . count($trackerCandidateRows) . "\n";
    echo 'chosen row     = ' . var_export($trackerBestRow, true) . "\n";
    echo 'half points    = ' . var_export($trackerHalfPoints, true) . "\n";
    echo 'estimated      = ' . ($trackerHalfEstimated ? 'yes' : 'no') . "\n";
    echo '2nd half pts   = ' . var_export($trackerSecondHalfPoints, true) . "\n";
    echo '</pre>';
}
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
.tracker-progress .tracker-row-max th { font-weight:700; }
.tracker-progress .tracker-max-tag { display:inline-block; margin-left:6px; padding:1px 6px; border-radius:4px; font-size:11px; font-weight:600; background:#404854; color:#d0d5df; text-transform:uppercase; letter-spacing:.04em; vertical-align:middle; }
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
                    $trackerIsSeasonMax = ($trackerTarget === $trackerSeasonMaxPoints);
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
                    <tr class="tracker-row <?= $trackerStyle['class'] ?><?= $trackerIsSeasonMax ? ' tracker-row-max' : '' ?>">
                        <th scope="row"><?= $trackerTarget ?> pts<?= $trackerIsSeasonMax ? ' <span class="tracker-max-tag">maximum</span>' : '' ?></th>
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
    <?php if ($trackerHalfEstimated): ?>
        <p class="tracker-muted"><span class="tracker-estimate-note">Estimate — no halfway snapshot matched this team row</span></p>
    <?php endif; ?>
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
                    $trackerIsHalfMax = ($trackerTarget === $trackerHalfMaxPoints);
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
                    <tr class="tracker-row <?= $trackerStyle['class'] ?><?= $trackerIsHalfMax ? ' tracker-row-max' : '' ?>">
                        <th scope="row"><?= $trackerTarget ?> pts<?= $trackerIsHalfMax ? ' <span class="tracker-max-tag">1st half max</span>' : '' ?></th>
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
                    $trackerIsSecondHalfMax = ($trackerTarget === $trackerSecondHalfMaxPoints);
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
                    <tr class="tracker-row <?= $trackerStyle['class'] ?><?= $trackerIsSecondHalfMax ? ' tracker-row-max' : '' ?>">
                        <th scope="row"><?= $trackerTarget ?> pts<?= $trackerIsSecondHalfMax ? ' <span class="tracker-max-tag">2nd half max</span>' : '' ?></th>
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