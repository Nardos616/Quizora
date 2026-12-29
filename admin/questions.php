<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Allow access only to logged-in administrators
if (!isAdmin()) {
    redirect('../auth/login.php');
}

// Initialize CSRF token for all POST forms
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

/**
 * Verify submitted CSRF token safely.
 */
function isValidCsrfToken($token)
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Format question type slug for display.
 */
function formatQuestionTypeLabel($type)
{
    return ucwords(str_replace(['_', '-'], ' ', (string) $type));
}

$pageTitle = "Manage Questions - Quizora Admin";
$errors = [];
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);
if ($flashError !== '') {
    $errors[] = $flashError;
}

$allowedTypes = ['multiple_choice', 'true_false', 'guessing'];
$allowedDifficulties = ['easy', 'medium', 'hard'];

// Load categories for dropdowns and filters
$categories = [];
$categoryIds = [];
try {
    $catStmt = $pdo->prepare("SELECT id, name FROM categories ORDER BY name ASC");
    $catStmt->execute();
    $categories = $catStmt->fetchAll();
    foreach ($categories as $cat) {
        $categoryIds[(int) $cat['id']] = true;
    }
} catch (PDOException $e) {
    error_log("Quizora admin categories load failed: " . $e->getMessage());
    $errors[] = "Unable to load categories from the database.";
}

// Track form state in case validation fails
$showAddForm = (isset($_GET['action']) && $_GET['action'] === 'add');
$addFormData = [
    'question_text' => '',
    'category_id' => 0,
    'question_type' => 'multiple_choice',
    'difficulty' => 'medium',
    'options' => ['', '', '', ''],
    'correct_option_index' => 0,
    'tf_answer' => 'True',
    'guess_answer' => '',
];

// ==========================================
// Handle POST Actions (with CSRF protection)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!isValidCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = "Security check failed (invalid CSRF token). Please refresh and try again.";
    } elseif ($action === 'toggle_active') {
        $questionId = (int) ($_POST['question_id'] ?? 0);
        $newStatus = ((int) ($_POST['new_status'] ?? 0) === 1) ? 1 : 0;

        if ($questionId > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE questions SET is_active = :is_active WHERE id = :id");
                $stmt->execute([
                    ':is_active' => $newStatus,
                    ':id' => $questionId,
                ]);
                logAdminActivity(
                    $pdo,
                    ($newStatus === 1) ? 'Activate Question' : 'Deactivate Question',
                    ($newStatus === 1)
                        ? "Activated question #{$questionId}"
                        : "Deactivated question #{$questionId}"
                );
                $_SESSION['flash_success'] = ($newStatus === 1)
                    ? "Question #{$questionId} has been activated."
                    : "Question #{$questionId} has been deactivated.";
                redirect('questions.php');
            } catch (PDOException $e) {
                error_log("Quizora toggle question status failed: " . $e->getMessage());
                $errors[] = "Unable to update question status.";
            }
        }
    } elseif ($action === 'delete_question') {
        $questionId = (int) ($_POST['question_id'] ?? 0);

        if ($questionId > 0) {
            try {
                // Prevent deleting questions that are referenced by game history
                $usageStmt = $pdo->prepare("SELECT COUNT(*) FROM session_answers WHERE question_id = :id");
                $usageStmt->execute([':id' => $questionId]);
                $usageCount = (int) $usageStmt->fetchColumn();

                if ($usageCount > 0) {
                    $_SESSION['flash_error'] = "Cannot delete question #{$questionId} because it is used in {$usageCount} recorded game answer(s). Deactivate it instead to preserve game history.";
                    redirect('questions.php');
                }

                $pdo->beginTransaction();

                $delOptStmt = $pdo->prepare("DELETE FROM question_options WHERE question_id = :id");
                $delOptStmt->execute([':id' => $questionId]);

                $delQStmt = $pdo->prepare("DELETE FROM questions WHERE id = :id");
                $delQStmt->execute([':id' => $questionId]);

                $pdo->commit();

                logAdminActivity($pdo, 'Delete Question', "Deleted question #{$questionId}");
                $_SESSION['flash_success'] = "Question #{$questionId} was deleted successfully.";
                redirect('questions.php');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Quizora delete question failed: " . $e->getMessage());
                $errors[] = "Unable to delete this question. It may be linked to existing records.";
            }
        }
    } elseif ($action === 'add_question') {
        $showAddForm = true;
        $questionText = trim($_POST['question_text'] ?? '');
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $questionType = strtolower(trim($_POST['question_type'] ?? 'multiple_choice'));
        $difficulty = strtolower(trim($_POST['difficulty'] ?? 'medium'));
        $rawOptions = (isset($_POST['options']) && is_array($_POST['options'])) ? $_POST['options'] : [];
        $options = [];
        for ($i = 0; $i < 4; $i++) {
            $options[$i] = trim((string) ($rawOptions[$i] ?? ''));
        }
        $correctOptionIndex = (isset($_POST['correct_option_index']) && ctype_digit((string) $_POST['correct_option_index']))
            ? (int) $_POST['correct_option_index']
            : -1;
        $tfAnswer = trim($_POST['tf_answer'] ?? 'True');
        $guessAnswer = trim($_POST['guess_answer'] ?? '');

        $addFormData = [
            'question_text' => $questionText,
            'category_id' => $categoryId,
            'question_type' => $questionType,
            'difficulty' => $difficulty,
            'options' => $options,
            'correct_option_index' => $correctOptionIndex,
            'tf_answer' => $tfAnswer,
            'guess_answer' => $guessAnswer,
        ];

        // Validate common fields
        if ($questionText === '') {
            $errors[] = "Question text is required.";
        }
        if ($categoryId <= 0 || !isset($categoryIds[$categoryId])) {
            $errors[] = "Please select a valid category.";
        }
        if (!in_array($questionType, $allowedTypes, true)) {
            $errors[] = "Please select a valid question type.";
        }
        if (!in_array($difficulty, $allowedDifficulties, true)) {
            $errors[] = "Please select a valid difficulty.";
        }

        // Validate type-specific fields
        $correctAnswerText = '';
        if ($questionType === 'multiple_choice') {
            foreach ($options as $i => $optText) {
                if ($optText === '') {
                    $errors[] = "All 4 answer choices are required for Multiple Choice questions.";
                    break;
                }
            }
            if ($correctOptionIndex < 0 || $correctOptionIndex > 3) {
                $errors[] = "Please choose which answer choice is correct.";
            } else {
                $correctAnswerText = $options[$correctOptionIndex];
            }
        } elseif ($questionType === 'true_false') {
            if (!in_array($tfAnswer, ['True', 'False'], true)) {
                $errors[] = "Please select either True or False as the correct answer.";
            } else {
                $correctAnswerText = $tfAnswer;
            }
        } elseif ($questionType === 'guessing') {
            if ($guessAnswer === '') {
                $errors[] = "Please provide the correct answer for the Guessing question.";
            } else {
                $correctAnswerText = $guessAnswer;
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                $insertQStmt = $pdo->prepare(
                    "INSERT INTO questions (category_id, question_text, question_type, correct_answer, difficulty, is_active)
                     VALUES (:category_id, :question_text, :question_type, :correct_answer, :difficulty, 1)"
                );
                $insertQStmt->execute([
                    ':category_id' => $categoryId,
                    ':question_text' => $questionText,
                    ':question_type' => $questionType,
                    ':correct_answer' => $correctAnswerText,
                    ':difficulty' => $difficulty,
                ]);
                $newQuestionId = (int) $pdo->lastInsertId();

                if ($questionType === 'multiple_choice') {
                    $insertOptStmt = $pdo->prepare(
                        "INSERT INTO question_options (question_id, option_text, is_correct)
                         VALUES (:question_id, :option_text, :is_correct)"
                    );
                    foreach ($options as $i => $optText) {
                        $insertOptStmt->execute([
                            ':question_id' => $newQuestionId,
                            ':option_text' => $optText,
                            ':is_correct' => ($i === $correctOptionIndex) ? 1 : 0,
                        ]);
                    }
                } elseif ($questionType === 'true_false') {
                    $insertOptStmt = $pdo->prepare(
                        "INSERT INTO question_options (question_id, option_text, is_correct)
                         VALUES (:question_id, :option_text, :is_correct)"
                    );
                    foreach (['True', 'False'] as $val) {
                        $insertOptStmt->execute([
                            ':question_id' => $newQuestionId,
                            ':option_text' => $val,
                            ':is_correct' => ($val === $tfAnswer) ? 1 : 0,
                        ]);
                    }
                }

                $pdo->commit();

                logAdminActivity($pdo, 'Add Question', "Added question #{$newQuestionId}");
                $_SESSION['flash_success'] = "Question #{$newQuestionId} added successfully!";
                redirect('questions.php');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Quizora add question failed: " . $e->getMessage());
                $errors[] = "Failed to save the new question. Please try again.";
            }
        }
    } elseif ($action === 'edit_question') {
        $questionId = (int) ($_POST['question_id'] ?? 0);
        $questionText = trim($_POST['question_text'] ?? '');
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $difficulty = strtolower(trim($_POST['difficulty'] ?? 'medium'));

        try {
            $origStmt = $pdo->prepare("SELECT id, question_type FROM questions WHERE id = :id LIMIT 1");
            $origStmt->execute([':id' => $questionId]);
            $originalQuestion = $origStmt->fetch();

            if (!$originalQuestion) {
                $errors[] = "Question not found.";
            } else {
                $questionType = $originalQuestion['question_type'];

                if ($questionText === '') {
                    $errors[] = "Question text is required.";
                }
                if ($categoryId <= 0 || !isset($categoryIds[$categoryId])) {
                    $errors[] = "Please select a valid category.";
                }
                if (!in_array($difficulty, $allowedDifficulties, true)) {
                    $errors[] = "Please select a valid difficulty.";
                }

                $correctAnswerText = '';
                $editOptionIds = $_POST['option_ids'] ?? [];
                $editOptionTexts = $_POST['options'] ?? [];
                $correctOptionIndex = isset($_POST['correct_option_index']) ? (int) $_POST['correct_option_index'] : -1;
                $tfAnswer = trim($_POST['tf_answer'] ?? 'True');
                $guessAnswer = trim($_POST['guess_answer'] ?? '');

                if ($questionType === 'multiple_choice') {
                    $optCount = max(4, count($editOptionTexts));
                    $cleanOptions = [];
                    for ($i = 0; $i < $optCount; $i++) {
                        $text = trim($editOptionTexts[$i] ?? '');
                        if ($text === '') {
                            $errors[] = "All answer choices must be filled in.";
                            break;
                        }
                        $cleanOptions[] = [
                            'id' => isset($editOptionIds[$i]) ? (int) $editOptionIds[$i] : 0,
                            'text' => $text,
                        ];
                    }
                    if ($correctOptionIndex < 0 || $correctOptionIndex >= count($cleanOptions)) {
                        $errors[] = "Please select which answer choice is correct.";
                    } else {
                        $correctAnswerText = $cleanOptions[$correctOptionIndex]['text'];
                    }
                } elseif ($questionType === 'true_false') {
                    if (!in_array($tfAnswer, ['True', 'False'], true)) {
                        $errors[] = "Please select either True or False.";
                    } else {
                        $correctAnswerText = $tfAnswer;
                    }
                } else {
                    if ($guessAnswer === '') {
                        $errors[] = "Please enter the correct answer.";
                    } else {
                        $correctAnswerText = $guessAnswer;
                    }
                }

                if (empty($errors)) {
                    $pdo->beginTransaction();

                    // Update core question record (preserving ID and relationships)
                    $updQStmt = $pdo->prepare(
                        "UPDATE questions
                         SET category_id = :category_id,
                             question_text = :question_text,
                             correct_answer = :correct_answer,
                             difficulty = :difficulty
                         WHERE id = :id"
                    );
                    $updQStmt->execute([
                        ':category_id' => $categoryId,
                        ':question_text' => $questionText,
                        ':correct_answer' => $correctAnswerText,
                        ':difficulty' => $difficulty,
                        ':id' => $questionId,
                    ]);

                    if ($questionType === 'multiple_choice') {
                        $updOptStmt = $pdo->prepare(
                            "UPDATE question_options
                             SET option_text = :option_text,
                                 is_correct = :is_correct
                             WHERE id = :opt_id
                               AND question_id = :question_id"
                        );
                        $insOptStmt = $pdo->prepare(
                            "INSERT INTO question_options (question_id, option_text, is_correct)
                             VALUES (:question_id, :option_text, :is_correct)"
                        );

                        foreach ($cleanOptions as $i => $optData) {
                            $isCorrectFlag = ($i === $correctOptionIndex) ? 1 : 0;
                            if ($optData['id'] > 0) {
                                $updOptStmt->execute([
                                    ':option_text' => $optData['text'],
                                    ':is_correct' => $isCorrectFlag,
                                    ':opt_id' => $optData['id'],
                                    ':question_id' => $questionId,
                                ]);
                            } else {
                                $insOptStmt->execute([
                                    ':question_id' => $questionId,
                                    ':option_text' => $optData['text'],
                                    ':is_correct' => $isCorrectFlag,
                                ]);
                            }
                        }
                    } elseif ($questionType === 'true_false') {
                        // Sync existing True/False option rows if present
                        $tfOptStmt = $pdo->prepare(
                            "SELECT id, option_text FROM question_options WHERE question_id = :question_id"
                        );
                        $tfOptStmt->execute([':question_id' => $questionId]);
                        $existingTfOpts = $tfOptStmt->fetchAll();

                        if (!empty($existingTfOpts)) {
                            $updTfStmt = $pdo->prepare(
                                "UPDATE question_options SET is_correct = :is_correct WHERE id = :id"
                            );
                            foreach ($existingTfOpts as $optRow) {
                                $updTfStmt->execute([
                                    ':is_correct' => (strcasecmp($optRow['option_text'], $tfAnswer) === 0) ? 1 : 0,
                                    ':id' => (int) $optRow['id'],
                                ]);
                            }
                        }
                    }

                    $pdo->commit();

                    logAdminActivity($pdo, 'Update Question', "Updated question #{$questionId}");
                    $_SESSION['flash_success'] = "Question #{$questionId} updated successfully!";
                    redirect('questions.php');
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Quizora edit question failed: " . $e->getMessage());
            $errors[] = "Failed to update the question. Please try again.";
        }
    }
}

// Load question for editing if requested via ?edit=<id>
$editingQuestion = null;
$editingOptions = [];
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;

if ($editId > 0) {
    try {
        $eqStmt = $pdo->prepare(
            "SELECT id, category_id, question_text, question_type, correct_answer, difficulty, is_active
             FROM questions
             WHERE id = :id
             LIMIT 1"
        );
        $eqStmt->execute([':id' => $editId]);
        $editingQuestion = $eqStmt->fetch();

        if ($editingQuestion) {
            $eoStmt = $pdo->prepare(
                "SELECT id, option_text, is_correct
                 FROM question_options
                 WHERE question_id = :question_id
                 ORDER BY id ASC"
            );
            $eoStmt->execute([':question_id' => $editId]);
            $editingOptions = $eoStmt->fetchAll();

            // Ensure 4 slots for multiple_choice editing
            if ($editingQuestion['question_type'] === 'multiple_choice') {
                while (count($editingOptions) < 4) {
                    $editingOptions[] = ['id' => 0, 'option_text' => '', 'is_correct' => 0];
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Quizora edit question load failed: " . $e->getMessage());
        $errors[] = "Unable to load that question for editing.";
    }
}

// ==========================================
// Search, Filter & Pagination Parameters
// ==========================================
$perPage = 10;
$search = trim($_GET['search'] ?? '');
$filterCategory = isset($_GET['category']) ? (int) $_GET['category'] : 0;
$filterDifficulty = strtolower(trim($_GET['difficulty'] ?? ''));
if (!in_array($filterDifficulty, $allowedDifficulties, true)) {
    $filterDifficulty = '';
}
$filterType = strtolower(trim($_GET['type'] ?? ''));
if (!in_array($filterType, $allowedTypes, true)) {
    $filterType = '';
}
$filterStatus = $_GET['status'] ?? '';
if (!in_array($filterStatus, ['1', '0'], true)) {
    $filterStatus = '';
}

$rawPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$currentPage = ($rawPage !== false && $rawPage >= 1) ? $rawPage : 1;

/**
 * Build a pagination URL while preserving active search and filters.
 */
function buildQuestionsPageUrl($page, $search, $filterCategory, $filterDifficulty, $filterType, $filterStatus)
{
    $query = ['page' => (int) $page];

    if ($search !== '') {
        $query['search'] = $search;
    }
    if ($filterCategory > 0) {
        $query['category'] = $filterCategory;
    }
    if ($filterDifficulty !== '') {
        $query['difficulty'] = $filterDifficulty;
    }
    if ($filterType !== '') {
        $query['type'] = $filterType;
    }
    if ($filterStatus !== '') {
        $query['status'] = $filterStatus;
    }

    return 'questions.php?' . http_build_query($query);
}

$questionSummary = [
    'total' => 0,
    'easy' => 0,
    'medium' => 0,
    'hard' => 0,
];

try {
    $summaryStmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN difficulty = 'easy' THEN 1 ELSE 0 END), 0) AS easy_count,
                COALESCE(SUM(CASE WHEN difficulty = 'medium' THEN 1 ELSE 0 END), 0) AS medium_count,
                COALESCE(SUM(CASE WHEN difficulty = 'hard' THEN 1 ELSE 0 END), 0) AS hard_count
         FROM questions"
    );
    $summaryStmt->execute();
    $summaryRow = $summaryStmt->fetch();
    if ($summaryRow) {
        $questionSummary = [
            'total' => (int) $summaryRow['total_count'],
            'easy' => (int) $summaryRow['easy_count'],
            'medium' => (int) $summaryRow['medium_count'],
            'hard' => (int) $summaryRow['hard_count'],
        ];
    }
} catch (PDOException $e) {
    error_log("Quizora question summary load failed: " . $e->getMessage());
}

$questions = [];
$totalQuestions = 0;
$totalPages = 1;

try {
    $whereSql = " WHERE 1=1";
    $params = [];

    if ($search !== '') {
        $whereSql .= " AND q.question_text LIKE :search";
        $params[':search'] = '%' . $search . '%';
    }
    if ($filterCategory > 0) {
        $whereSql .= " AND q.category_id = :category_id";
        $params[':category_id'] = $filterCategory;
    }
    if ($filterDifficulty !== '') {
        $whereSql .= " AND q.difficulty = :difficulty";
        $params[':difficulty'] = $filterDifficulty;
    }
    if ($filterType !== '') {
        $whereSql .= " AND q.question_type = :question_type";
        $params[':question_type'] = $filterType;
    }
    if ($filterStatus !== '') {
        $whereSql .= " AND q.is_active = :is_active";
        $params[':is_active'] = (int) $filterStatus;
    }

    // 1. Count total matching questions for pagination
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM questions q" . $whereSql);
    $countStmt->execute($params);
    $totalQuestions = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalQuestions / $perPage));
    if ($currentPage > $totalPages) {
        $currentPage = $totalPages;
    }
    $offset = ($currentPage - 1) * $perPage;

    // 2. Fetch only the current page of questions using LIMIT and OFFSET
    $sql = "SELECT q.id,
                   q.question_text,
                   q.question_type,
                   q.difficulty,
                   q.correct_answer,
                   q.is_active,
                   c.name AS category_name,
                   (SELECT qo.option_text
                    FROM question_options qo
                    WHERE qo.question_id = q.id AND qo.is_correct = 1
                    LIMIT 1) AS correct_option_text
            FROM questions q
            INNER JOIN categories c ON q.category_id = c.id"
            . $whereSql
            . " ORDER BY q.id DESC
                LIMIT :limit OFFSET :offset";

    $qListStmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $paramType = is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR;
        $qListStmt->bindValue($key, $val, $paramType);
    }
    $qListStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $qListStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $qListStmt->execute();
    $questions = $qListStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Quizora questions list load failed: " . $e->getMessage());
    $errors[] = "Unable to load questions right now.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($pageTitle); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .admin-badge {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 0.22rem 0.65rem;
            border-radius: 999px;
            background: rgba(236, 72, 153, 0.16);
            border: 1px solid rgba(236, 72, 153, 0.45);
            color: #f9a8d4;
            margin-bottom: 0.5rem;
        }

        .q-alert {
            padding: 0.9rem 1.1rem;
            border-radius: var(--radius-md);
            font-size: 0.92rem;
            line-height: 1.45;
        }

        .q-alert ul {
            list-style: disc;
            padding-left: 1.25rem;
        }

        .q-alert-error {
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }

        .q-alert-success {
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
        }

        /* Compact Question Statistics Summary */
        .q-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
        }

        .q-stats-grid .stat-card {
            padding: 1.1rem 1.25rem;
        }

        @media (max-width: 1024px) {
            .q-stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 560px) {
            .q-stats-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Filter Bar */
        .filter-bar {
            display: grid;
            grid-template-columns: 1.8fr 1fr 1fr 1fr 1fr auto;
            gap: 0.85rem;
            align-items: end;
        }

        .field-group {
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
        }

        .field-group label {
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--text-muted);
        }

        .field-input,
        .field-select,
        .field-textarea {
            width: 100%;
            padding: 0.72rem 0.9rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            background-color: var(--bg-surface);
            color: var(--text-main);
            font-family: var(--font-sans);
            font-size: 0.93rem;
            outline: none;
            transition: border-color var(--transition), box-shadow var(--transition);
        }

        .field-textarea {
            min-height: 92px;
            resize: vertical;
        }

        .field-input:focus,
        .field-select:focus,
        .field-textarea:focus {
            border-color: var(--accent-secondary);
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.18);
        }

        /* Form Panel */
        .form-panel {
            display: none;
        }

        .form-panel.open {
            display: block;
        }

        .form-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
        }

        .form-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
        }

        .form-stack {
            display: flex;
            flex-direction: column;
            gap: 1.15rem;
        }

        .options-editor {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.85rem;
        }

        .option-editor-row {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 0.5rem 0.7rem;
        }

        .option-editor-row input[type="radio"] {
            accent-color: #10b981;
            width: 18px;
            height: 18px;
            cursor: pointer;
            flex-shrink: 0;
        }

        .form-actions {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        /* Questions Table */
        .q-table-wrap {
            overflow-x: auto;
        }

        .q-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
        }

        .q-table th,
        .q-table td {
            text-align: left;
            padding: 0.9rem 0.85rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.9rem;
            vertical-align: top;
        }

        .q-table th {
            color: var(--text-muted);
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.7px;
        }

        .q-table tbody tr:last-child td {
            border-bottom: none;
        }

        .q-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .q-text-cell {
            max-width: 280px;
            line-height: 1.45;
        }

        .pill {
            display: inline-block;
            padding: 0.22rem 0.65rem;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .pill-active {
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid rgba(16, 185, 129, 0.42);
            color: #6ee7b7;
        }

        .pill-inactive {
            background: rgba(148, 163, 184, 0.14);
            border: 1px solid rgba(148, 163, 184, 0.35);
            color: #cbd5e1;
        }

        .pill-easy {
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.38);
            color: #6ee7b7;
        }

        .pill-medium {
            background: rgba(245, 158, 11, 0.14);
            border: 1px solid rgba(245, 158, 11, 0.4);
            color: #fcd34d;
        }

        .pill-hard {
            background: rgba(239, 68, 68, 0.14);
            border: 1px solid rgba(239, 68, 68, 0.42);
            color: #fca5a5;
        }

        .actions-cell {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            flex-wrap: wrap;
        }

        .btn-xs {
            padding: 0.36rem 0.72rem;
            font-size: 0.78rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid var(--border-color);
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-main);
            transition: background-color var(--transition), border-color var(--transition);
        }

        .btn-xs:hover {
            background: rgba(255, 255, 255, 0.12);
        }

        .btn-xs-edit {
            border-color: rgba(6, 182, 212, 0.45);
            color: #67e8f9;
        }

        .btn-xs-toggle {
            border-color: rgba(245, 158, 11, 0.45);
            color: #fcd34d;
        }

        .btn-xs-delete {
            border-color: rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }

        .btn-xs-delete:hover {
            background: rgba(239, 68, 68, 0.18);
        }

        .helper-note {
            font-size: 0.82rem;
            color: var(--text-muted);
        }

        .hidden {
            display: none;
        }

        /* Pagination */
        .pagination-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 1.25rem;
            padding-top: 1.15rem;
            border-top: 1px solid var(--border-color);
        }

        .pagination-info {
            font-size: 0.88rem;
            color: var(--text-muted);
        }

        .pagination-controls {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            flex-wrap: wrap;
        }

        .page-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            height: 36px;
            padding: 0 0.7rem;
            border-radius: 9px;
            font-size: 0.86rem;
            font-weight: 600;
            border: 1px solid var(--border-color);
            background: rgba(255, 255, 255, 0.04);
            color: var(--text-main);
            transition: background-color var(--transition), border-color var(--transition);
        }

        .page-link:hover {
            background: rgba(255, 255, 255, 0.12);
            border-color: rgba(6, 182, 212, 0.5);
        }

        .page-link.active {
            background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
            border-color: transparent;
            color: #ffffff;
        }

        .page-link.disabled {
            opacity: 0.4;
            pointer-events: none;
        }

        @media (max-width: 1100px) {
            .filter-bar {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .form-grid-3,
            .form-grid-2,
            .options-editor,
            .filter-bar {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-layout">
        <!-- Mobile Sidebar Overlay -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Admin Sidebar Navigation -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <a href="dashboard.php" class="logo">
                    <span class="logo-icon">Q</span>
                    <span class="logo-text">Quiz<span>ora</span></span>
                </a>
                <button class="sidebar-close" id="sidebarClose" aria-label="Close sidebar">&times;</button>
            </div>

            <nav class="sidebar-nav" aria-label="Admin navigation">
                <a href="dashboard.php" class="sidebar-link">
                    <span class="sidebar-icon">📊</span>
                    <span>Dashboard</span>
                </a>
                <a href="questions.php" class="sidebar-link active">
                    <span class="sidebar-icon">❓</span>
                    <span>Manage Questions</span>
                </a>
                <a href="categories.php" class="sidebar-link">
                    <span class="sidebar-icon">🗂️</span>
                    <span>Manage Categories</span>
                </a>
                <a href="users.php" class="sidebar-link">
                    <span class="sidebar-icon">👥</span>
                    <span>Manage Users</span>
                </a>
                <a href="statistics.php" class="sidebar-link">
                    <span class="sidebar-icon">📈</span>
                    <span>Game Statistics</span>
                </a>
                <a href="profile.php" class="sidebar-link">
                    <span class="sidebar-icon">👤</span>
                    <span>My Profile</span>
                </a>
                <a href="../auth/logout.php" class="sidebar-link logout">
                    <span class="sidebar-icon">🚪</span>
                    <span>Logout</span>
                </a>
            </nav>
        </aside>

        <!-- Main Content Area -->
        <div class="dashboard-main">
            <!-- Mobile Top Bar -->
            <header class="dashboard-topbar">
                <a href="dashboard.php" class="logo">
                    <span class="logo-icon">Q</span>
                    <span class="logo-text">Quiz<span>ora</span></span>
                </a>
                <button class="menu-toggle" id="sidebarToggle" aria-label="Open menu" style="display: inline-flex;">&#9776;</button>
            </header>

            <main class="dashboard-content">
                <!-- Page Header -->
                <section class="welcome-banner">
                    <div>
                        <span class="admin-badge">Admin Panel</span>
                        <h1>Manage <span>Questions</span></h1>
                        <p>Add, edit, filter, activate, or safely remove Quizora questions across all categories.</p>
                    </div>
                    <button type="button" class="btn btn-primary" id="toggleAddFormBtn">+ Add Question</button>
                </section>

                <!-- Feedback Messages -->
                <?php if ($success !== ''): ?>
                    <div class="q-alert q-alert-success" role="status">
                        <?php echo escape($success); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="q-alert q-alert-error" role="alert">
                        <ul>
                            <?php foreach ($errors as $err): ?>
                                <li><?php echo escape($err); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Add Question Form Panel -->
                <section class="panel-card form-panel <?php echo $showAddForm ? 'open' : ''; ?>" id="addQuestionPanel" aria-labelledby="add-q-heading">
                    <div class="dash-section-header">
                        <h2 id="add-q-heading">Add New Question</h2>
                        <button type="button" class="btn-xs" id="closeAddFormBtn">Cancel</button>
                    </div>

                    <form action="questions.php" method="POST" class="form-stack">
                        <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                        <input type="hidden" name="action" value="add_question">

                        <div class="field-group">
                            <label for="add_question_text">Question Text</label>
                            <textarea id="add_question_text" name="question_text" class="field-textarea" placeholder="Enter the question..." required><?php echo escape($addFormData['question_text']); ?></textarea>
                        </div>

                        <div class="form-grid-3">
                            <div class="field-group">
                                <label for="add_category_id">Category</label>
                                <select id="add_category_id" name="category_id" class="field-select" required>
                                    <option value="">Select category</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo (int) $cat['id']; ?>" <?php echo ((int) $addFormData['category_id'] === (int) $cat['id']) ? 'selected' : ''; ?>>
                                            <?php echo escape($cat['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="field-group">
                                <label for="add_question_type">Question Type</label>
                                <select id="add_question_type" name="question_type" class="field-select" required>
                                    <option value="multiple_choice" <?php echo ($addFormData['question_type'] === 'multiple_choice') ? 'selected' : ''; ?>>Multiple Choice</option>
                                    <option value="true_false" <?php echo ($addFormData['question_type'] === 'true_false') ? 'selected' : ''; ?>>True / False</option>
                                    <option value="guessing" <?php echo ($addFormData['question_type'] === 'guessing') ? 'selected' : ''; ?>>Guessing</option>
                                </select>
                            </div>

                            <div class="field-group">
                                <label for="add_difficulty">Difficulty</label>
                                <select id="add_difficulty" name="difficulty" class="field-select" required>
                                    <option value="easy" <?php echo ($addFormData['difficulty'] === 'easy') ? 'selected' : ''; ?>>Easy</option>
                                    <option value="medium" <?php echo ($addFormData['difficulty'] === 'medium') ? 'selected' : ''; ?>>Medium</option>
                                    <option value="hard" <?php echo ($addFormData['difficulty'] === 'hard') ? 'selected' : ''; ?>>Hard</option>
                                </select>
                            </div>
                        </div>

                        <!-- Multiple Choice Inputs -->
                        <div id="addMcFields" class="field-group <?php echo ($addFormData['question_type'] !== 'multiple_choice') ? 'hidden' : ''; ?>">
                            <label>Answer Choices (select the radio button for the correct answer)</label>
                            <div class="options-editor">
                                <?php for ($i = 0; $i < 4; $i++): ?>
                                    <div class="option-editor-row">
                                        <input
                                            type="radio"
                                            name="correct_option_index"
                                            value="<?php echo $i; ?>"
                                            <?php echo ((int) $addFormData['correct_option_index'] === $i) ? 'checked' : ''; ?>
                                            aria-label="Mark choice <?php echo $i + 1; ?> as correct"
                                        >
                                        <input
                                            type="text"
                                            name="options[]"
                                            class="field-input"
                                            placeholder="Choice <?php echo $i + 1; ?>"
                                            value="<?php echo escape($addFormData['options'][$i]); ?>"
                                        >
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <!-- True / False Inputs -->
                        <div id="addTfFields" class="field-group <?php echo ($addFormData['question_type'] !== 'true_false') ? 'hidden' : ''; ?>">
                            <label for="add_tf_answer">Correct Answer (True / False)</label>
                            <select id="add_tf_answer" name="tf_answer" class="field-select">
                                <option value="True" <?php echo ($addFormData['tf_answer'] === 'True') ? 'selected' : ''; ?>>True</option>
                                <option value="False" <?php echo ($addFormData['tf_answer'] === 'False') ? 'selected' : ''; ?>>False</option>
                            </select>
                        </div>

                        <!-- Guessing Inputs -->
                        <div id="addGuessFields" class="field-group <?php echo ($addFormData['question_type'] !== 'guessing') ? 'hidden' : ''; ?>">
                            <label for="add_guess_answer">Correct Answer (Guessing)</label>
                            <input
                                type="text"
                                id="add_guess_answer"
                                name="guess_answer"
                                class="field-input"
                                placeholder="Enter the exact expected answer"
                                value="<?php echo escape($addFormData['guess_answer']); ?>"
                            >
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Save Question</button>
                            <button type="button" class="btn btn-outline" id="cancelAddFormBtn">Cancel</button>
                        </div>
                    </form>
                </section>

                <!-- Edit Question Form Panel -->
                <?php if ($editingQuestion): ?>
                    <section class="panel-card" aria-labelledby="edit-q-heading">
                        <div class="dash-section-header">
                            <h2 id="edit-q-heading">Edit Question #<?php echo (int) $editingQuestion['id']; ?> (<?php echo escape(formatQuestionTypeLabel($editingQuestion['question_type'])); ?>)</h2>
                            <a href="questions.php" class="btn-xs">Cancel</a>
                        </div>

                        <form action="questions.php" method="POST" class="form-stack">
                            <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                            <input type="hidden" name="action" value="edit_question">
                            <input type="hidden" name="question_id" value="<?php echo (int) $editingQuestion['id']; ?>">

                            <div class="field-group">
                                <label for="edit_question_text">Question Text</label>
                                <textarea id="edit_question_text" name="question_text" class="field-textarea" required><?php echo escape($editingQuestion['question_text']); ?></textarea>
                            </div>

                            <div class="form-grid-2">
                                <div class="field-group">
                                    <label for="edit_category_id">Category</label>
                                    <select id="edit_category_id" name="category_id" class="field-select" required>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?php echo (int) $cat['id']; ?>" <?php echo ((int) $editingQuestion['category_id'] === (int) $cat['id']) ? 'selected' : ''; ?>>
                                                <?php echo escape($cat['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="field-group">
                                    <label for="edit_difficulty">Difficulty</label>
                                    <select id="edit_difficulty" name="difficulty" class="field-select" required>
                                        <option value="easy" <?php echo ($editingQuestion['difficulty'] === 'easy') ? 'selected' : ''; ?>>Easy</option>
                                        <option value="medium" <?php echo ($editingQuestion['difficulty'] === 'medium') ? 'selected' : ''; ?>>Medium</option>
                                        <option value="hard" <?php echo ($editingQuestion['difficulty'] === 'hard') ? 'selected' : ''; ?>>Hard</option>
                                    </select>
                                </div>
                            </div>

                            <?php if ($editingQuestion['question_type'] === 'multiple_choice'): ?>
                                <div class="field-group">
                                    <label>Answer Choices (existing option IDs are preserved)</label>
                                    <div class="options-editor">
                                        <?php foreach ($editingOptions as $idx => $opt): ?>
                                            <div class="option-editor-row">
                                                <input type="hidden" name="option_ids[]" value="<?php echo (int) $opt['id']; ?>">
                                                <input
                                                    type="radio"
                                                    name="correct_option_index"
                                                    value="<?php echo $idx; ?>"
                                                    <?php echo ((int) $opt['is_correct'] === 1) ? 'checked' : ''; ?>
                                                    required
                                                    aria-label="Mark choice <?php echo $idx + 1; ?> as correct"
                                                >
                                                <input
                                                    type="text"
                                                    name="options[]"
                                                    class="field-input"
                                                    value="<?php echo escape($opt['option_text']); ?>"
                                                    required
                                                >
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php elseif ($editingQuestion['question_type'] === 'true_false'): ?>
                                <div class="field-group">
                                    <label for="edit_tf_answer">Correct Answer</label>
                                    <select id="edit_tf_answer" name="tf_answer" class="field-select" required>
                                        <option value="True" <?php echo (strcasecmp((string) $editingQuestion['correct_answer'], 'True') === 0) ? 'selected' : ''; ?>>True</option>
                                        <option value="False" <?php echo (strcasecmp((string) $editingQuestion['correct_answer'], 'False') === 0) ? 'selected' : ''; ?>>False</option>
                                    </select>
                                </div>
                            <?php else: ?>
                                <div class="field-group">
                                    <label for="edit_guess_answer">Correct Answer</label>
                                    <input
                                        type="text"
                                        id="edit_guess_answer"
                                        name="guess_answer"
                                        class="field-input"
                                        value="<?php echo escape($editingQuestion['correct_answer'] ?? ''); ?>"
                                        required
                                    >
                                </div>
                            <?php endif; ?>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Update Question</button>
                                <a href="questions.php" class="btn btn-outline">Cancel</a>
                            </div>
                        </form>
                    </section>
                <?php endif; ?>

                <!-- Question Statistics Summary -->
                <section class="q-stats-grid" aria-label="Question statistics summary">
                    <article class="stat-card">
                        <div class="stat-icon">❓</div>
                        <div>
                            <p class="stat-label">Total Questions</p>
                            <p class="stat-value"><?php echo $questionSummary['total']; ?></p>
                        </div>
                    </article>

                    <article class="stat-card">
                        <div class="stat-icon">🟢</div>
                        <div>
                            <p class="stat-label">Easy</p>
                            <p class="stat-value"><?php echo $questionSummary['easy']; ?></p>
                        </div>
                    </article>

                    <article class="stat-card">
                        <div class="stat-icon">🟡</div>
                        <div>
                            <p class="stat-label">Medium</p>
                            <p class="stat-value"><?php echo $questionSummary['medium']; ?></p>
                        </div>
                    </article>

                    <article class="stat-card">
                        <div class="stat-icon">🔴</div>
                        <div>
                            <p class="stat-label">Hard</p>
                            <p class="stat-value"><?php echo $questionSummary['hard']; ?></p>
                        </div>
                    </article>
                </section>

                <!-- Search & Filters -->
                <section class="panel-card" aria-label="Search and filter questions">
                    <form action="questions.php" method="GET" class="filter-bar">
                        <div class="field-group">
                            <label for="searchInput">Search Text</label>
                            <input
                                type="text"
                                id="searchInput"
                                name="search"
                                class="field-input"
                                placeholder="Search question text..."
                                value="<?php echo escape($search); ?>"
                            >
                        </div>

                        <div class="field-group">
                            <label for="filterCategory">Category</label>
                            <select id="filterCategory" name="category" class="field-select">
                                <option value="0">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo (int) $cat['id']; ?>" <?php echo ($filterCategory === (int) $cat['id']) ? 'selected' : ''; ?>>
                                        <?php echo escape($cat['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field-group">
                            <label for="filterDifficulty">Difficulty</label>
                            <select id="filterDifficulty" name="difficulty" class="field-select">
                                <option value="">All Difficulties</option>
                                <option value="easy" <?php echo ($filterDifficulty === 'easy') ? 'selected' : ''; ?>>Easy</option>
                                <option value="medium" <?php echo ($filterDifficulty === 'medium') ? 'selected' : ''; ?>>Medium</option>
                                <option value="hard" <?php echo ($filterDifficulty === 'hard') ? 'selected' : ''; ?>>Hard</option>
                            </select>
                        </div>

                        <div class="field-group">
                            <label for="filterType">Type</label>
                            <select id="filterType" name="type" class="field-select">
                                <option value="">All Types</option>
                                <option value="multiple_choice" <?php echo ($filterType === 'multiple_choice') ? 'selected' : ''; ?>>Multiple Choice</option>
                                <option value="true_false" <?php echo ($filterType === 'true_false') ? 'selected' : ''; ?>>True / False</option>
                                <option value="guessing" <?php echo ($filterType === 'guessing') ? 'selected' : ''; ?>>Guessing</option>
                            </select>
                        </div>

                        <div class="field-group">
                            <label for="filterStatus">Status</label>
                            <select id="filterStatus" name="status" class="field-select">
                                <option value="">All Statuses</option>
                                <option value="1" <?php echo ($filterStatus === '1') ? 'selected' : ''; ?>>Active</option>
                                <option value="0" <?php echo ($filterStatus === '0') ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Filter</button>
                            <a href="questions.php" class="btn btn-outline">Clear Filters</a>
                        </div>
                    </form>
                </section>

                <!-- Questions Table -->
                <section aria-labelledby="questions-table-heading">
                    <div class="dash-section-header">
                        <h2 id="questions-table-heading">All Questions (<?php echo $totalQuestions; ?>)</h2>
                        <span class="helper-note">Page <?php echo $currentPage; ?> of <?php echo $totalPages; ?></span>
                    </div>

                    <div class="panel-card">
                        <?php if (empty($questions)): ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">📭</div>
                                <h3>No questions found</h3>
                                <p>Try adjusting your search/filters or click <strong>+ Add Question</strong> to create one.</p>
                            </div>
                        <?php else: ?>
                            <div class="q-table-wrap">
                                <table class="q-table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Question</th>
                                            <th>Category</th>
                                            <th>Type</th>
                                            <th>Difficulty</th>
                                            <th>Correct Answer</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($questions as $q): ?>
                                            <?php
                                            $qid = (int) $q['id'];
                                            $isActive = ((int) $q['is_active'] === 1);
                                            $diff = strtolower($q['difficulty'] ?? 'medium');
                                            $diffClass = in_array($diff, $allowedDifficulties, true) ? 'pill-' . $diff : 'pill-medium';
                                            $displayAnswer = $q['correct_option_text'] ?: ($q['correct_answer'] ?: '—');
                                            ?>
                                            <tr>
                                                <td>#<?php echo $qid; ?></td>
                                                <td class="q-text-cell"><?php echo escape($q['question_text']); ?></td>
                                                <td><?php echo escape($q['category_name']); ?></td>
                                                <td><?php echo escape(formatQuestionTypeLabel($q['question_type'])); ?></td>
                                                <td>
                                                    <span class="pill <?php echo escape($diffClass); ?>">
                                                        <?php echo escape(ucfirst($diff)); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo escape($displayAnswer); ?></td>
                                                <td>
                                                    <span class="pill <?php echo $isActive ? 'pill-active' : 'pill-inactive'; ?>">
                                                        <?php echo $isActive ? 'Active' : 'Inactive'; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="actions-cell">
                                                        <a href="questions.php?edit=<?php echo $qid; ?>" class="btn-xs btn-xs-edit">Edit</a>

                                                        <form action="questions.php" method="POST" style="display:inline;">
                                                            <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                                                            <input type="hidden" name="action" value="toggle_active">
                                                            <input type="hidden" name="question_id" value="<?php echo $qid; ?>">
                                                            <input type="hidden" name="new_status" value="<?php echo $isActive ? 0 : 1; ?>">
                                                            <button type="submit" class="btn-xs btn-xs-toggle">
                                                                <?php echo $isActive ? 'Deactivate' : 'Activate'; ?>
                                                            </button>
                                                        </form>

                                                        <form action="questions.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete Question #<?php echo $qid; ?>?');">
                                                            <input type="hidden" name="csrf_token" value="<?php echo escape($csrfToken); ?>">
                                                            <input type="hidden" name="action" value="delete_question">
                                                            <input type="hidden" name="question_id" value="<?php echo $qid; ?>">
                                                            <button type="submit" class="btn-xs btn-xs-delete">Delete</button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php if ($totalPages > 1): ?>
                                <nav class="pagination-bar" aria-label="Questions pagination">
                                    <p class="pagination-info">
                                        Showing page <strong><?php echo $currentPage; ?></strong> of <strong><?php echo $totalPages; ?></strong>
                                        (<?php echo $totalQuestions; ?> total question<?php echo $totalQuestions === 1 ? '' : 's'; ?>)
                                    </p>

                                    <div class="pagination-controls">
                                        <?php if ($currentPage > 1): ?>
                                            <a
                                                href="<?php echo escape(buildQuestionsPageUrl($currentPage - 1, $search, $filterCategory, $filterDifficulty, $filterType, $filterStatus)); ?>"
                                                class="page-link"
                                            >&larr; Previous</a>
                                        <?php else: ?>
                                            <span class="page-link disabled">&larr; Previous</span>
                                        <?php endif; ?>

                                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                            <a
                                                href="<?php echo escape(buildQuestionsPageUrl($p, $search, $filterCategory, $filterDifficulty, $filterType, $filterStatus)); ?>"
                                                class="page-link <?php echo ($p === $currentPage) ? 'active' : ''; ?>"
                                                <?php echo ($p === $currentPage) ? 'aria-current="page"' : ''; ?>
                                            ><?php echo $p; ?></a>
                                        <?php endfor; ?>

                                        <?php if ($currentPage < $totalPages): ?>
                                            <a
                                                href="<?php echo escape(buildQuestionsPageUrl($currentPage + 1, $search, $filterCategory, $filterDifficulty, $filterType, $filterStatus)); ?>"
                                                class="page-link"
                                            >Next &rarr;</a>
                                        <?php else: ?>
                                            <span class="page-link disabled">Next &rarr;</span>
                                        <?php endif; ?>
                                    </div>
                                </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <script>
        // Mobile sidebar toggle
        const sidebar = document.getElementById("sidebar");
        const sidebarToggle = document.getElementById("sidebarToggle");
        const sidebarClose = document.getElementById("sidebarClose");
        const sidebarOverlay = document.getElementById("sidebarOverlay");

        function openSidebar() {
            sidebar.classList.add("open");
            sidebarOverlay.classList.add("open");
        }
        function closeSidebar() {
            sidebar.classList.remove("open");
            sidebarOverlay.classList.remove("open");
        }

        if (sidebarToggle) sidebarToggle.addEventListener("click", openSidebar);
        if (sidebarClose) sidebarClose.addEventListener("click", closeSidebar);
        if (sidebarOverlay) sidebarOverlay.addEventListener("click", closeSidebar);

        // Toggle Add Question form panel
        const addPanel = document.getElementById("addQuestionPanel");
        const toggleAddBtn = document.getElementById("toggleAddFormBtn");
        const closeAddBtn = document.getElementById("closeAddFormBtn");
        const cancelAddBtn = document.getElementById("cancelAddFormBtn");

        function openAddPanel() {
            addPanel.classList.add("open");
            addPanel.scrollIntoView({ behavior: "smooth", block: "start" });
        }
        function closeAddPanel() {
            addPanel.classList.remove("open");
        }

        if (toggleAddBtn) toggleAddBtn.addEventListener("click", openAddPanel);
        if (closeAddBtn) closeAddBtn.addEventListener("click", closeAddPanel);
        if (cancelAddBtn) cancelAddBtn.addEventListener("click", closeAddPanel);

        // Show/hide type-specific answer fields in the Add form
        const typeSelect = document.getElementById("add_question_type");
        const mcFields = document.getElementById("addMcFields");
        const tfFields = document.getElementById("addTfFields");
        const guessFields = document.getElementById("addGuessFields");

        function updateAddTypeFields() {
            if (!typeSelect) return;
            const val = typeSelect.value;
            const isMc = val === "multiple_choice";
            const isTf = val === "true_false";
            const isGuess = val === "guessing";

            mcFields.classList.toggle("hidden", !isMc);
            tfFields.classList.toggle("hidden", !isTf);
            guessFields.classList.toggle("hidden", !isGuess);

            mcFields.querySelectorAll('input[name="options[]"]').forEach((input) => {
                input.required = isMc;
            });
            mcFields.querySelectorAll('input[name="correct_option_index"]').forEach((radio) => {
                radio.required = isMc;
            });
            const guessInput = document.getElementById("add_guess_answer");
            if (guessInput) guessInput.required = isGuess;
        }

        if (typeSelect) {
            typeSelect.addEventListener("change", updateAddTypeFields);
            updateAddTypeFields();
        }
    </script>
</body>
</html>
