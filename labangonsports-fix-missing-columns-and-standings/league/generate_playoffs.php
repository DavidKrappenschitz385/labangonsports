<?php
require_once '../config/database.php';
require_once '../includes/LeagueManager.php';
requireLogin();

$league_id = $_GET['id'] ?? null;
if (!$league_id) {
    showMessage("League ID is required!", "error");
    redirect('browse_leagues.php');
}

$database = new Database();
$db = $database->connect();
$current_user = getCurrentUser();

// Get league details
$league_query = "SELECT * FROM leagues WHERE id = :league_id";
$league_stmt = $db->prepare($league_query);
$league_stmt->bindParam(':league_id', $league_id);
$league_stmt->execute();
$league = $league_stmt->fetch(PDO::FETCH_ASSOC);

if (!$league || ($league['created_by'] != $current_user['id'] && $current_user['role'] != 'admin')) {
    showMessage("You are not authorized to manage this league.", "error");
    redirect('view_league.php?id=' . $league_id);
}

// Check if phase allows playoff generation
$current_phase = $league['current_phase'] ?? 'round_robin';
if ($current_phase != 'round_robin_completed' && $current_phase != 'round_robin') {
    // If it's still 'round_robin', we double check if matches are actually done
    // because maybe status update failed or manual intervention needed.

    // Check pending matches
    $query = "SELECT COUNT(*) FROM matches
              WHERE league_id = :league_id
              AND (stage = 'round_robin' OR stage IS NULL)
              AND status != 'completed' AND status != 'cancelled'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':league_id', $league_id);
    $stmt->execute();
    $pending = $stmt->fetchColumn();

    if ($pending > 0) {
        showMessage("Cannot generate playoffs. Round Robin matches are not finished.", "error");
        redirect('view_league.php?id=' . $league_id);
    }
}

if ($current_phase == 'playoffs' || $current_phase == 'completed') {
    showMessage("Playoffs already generated.", "error");
    redirect('view_league.php?id=' . $league_id);
}

// Generate Playoffs
$leagueManager = new LeagueManager();
try {
    $leagueManager->generatePlayoffs($league_id);
    showMessage("Playoff bracket generated successfully!", "success");
} catch (Exception $e) {
    showMessage("Failed to generate playoffs: " . $e->getMessage(), "error");
}

redirect('view_league.php?id=' . $league_id);
?>
