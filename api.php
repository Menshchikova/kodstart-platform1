<?php
require_once 'config.php';

$action = $_GET['action'] ?? '';

// ========== РЕГИСТРАЦИЯ ==========
if ($action === 'register') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $username = $data['username'];
    $password = $data['password'];
    $email = $data['email'];
    $fullName = $data['fullName'];
    
    // Проверка существования пользователя
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Пользователь уже существует']);
        exit;
    }
    
    // Добавление нового пользователя
    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name) VALUES (?, ?, ?, ?)");
    $result = $stmt->execute([$username, $password, $email, $fullName]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Регистрация успешна!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Ошибка регистрации']);
    }
    exit;
}

// ========== ВХОД ==========
if ($action === 'login') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $username = $data['username'];
    $password = $data['password'];
    
    // Проверка админа
    if ($username === 'admin' && $password === 'admin') {
        echo json_encode([
            'success' => true,
            'user' => [
                'id' => 0,
                'username' => 'admin',
                'fullName' => 'Администратор',
                'role' => 'admin',
                'rating' => 0,
                'level' => 'Админ'
            ]
        ]);
        exit;
    }
    
    // Поиск пользователя
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
    $stmt->execute([$username, $password]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        // Получаем прогресс пользователя
        $stmt = $pdo->prepare("SELECT lesson_id, completed, code FROM user_progress WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $progress = [];
        while ($row = $stmt->fetch()) {
            $progress[$row['lesson_id']] = [
                'completed' => $row['completed'] == 1,
                'code' => $row['code']
            ];
        }
        
        // Получаем достижения пользователя
        $stmt = $pdo->prepare("SELECT achievement_id FROM user_achievements WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $achievements = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Получаем результаты тестов
        $stmt = $pdo->prepare("SELECT test_id, score, passed FROM test_results WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $testResults = [];
        while ($row = $stmt->fetch()) {
            $testResults[$row['test_id']] = [
                'score' => $row['score'],
                'passed' => $row['passed'] == 1
            ];
        }
        
        echo json_encode([
            'success' => true,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'fullName' => $user['full_name'],
                'email' => $user['email'],
                'role' => $user['role'],
                'rating' => $user['rating'],
                'level' => $user['level'],
                'joinDate' => $user['join_date'],
                'progress' => $progress,
                'achievements' => $achievements,
                'testResults' => $testResults
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Неверный логин или пароль']);
    }
    exit;
}

// ========== ОБНОВЛЕНИЕ ПРОГРЕССА ==========
if ($action === 'update_progress') {
    $data = json_decode(file_get_contents('php://input'), true);
    $userId = $data['user_id'];
    $lessonId = $data['lesson_id'];
    $completed = $data['completed'] ? 1 : 0;
    $code = $data['code'];
    
    // Проверяем, есть ли запись
    $stmt = $pdo->prepare("SELECT id FROM user_progress WHERE user_id = ? AND lesson_id = ?");
    $stmt->execute([$userId, $lessonId]);
    
    if ($stmt->fetch()) {
        // Обновляем существующую
        $stmt = $pdo->prepare("UPDATE user_progress SET completed = ?, code = ?, completed_at = NOW() WHERE user_id = ? AND lesson_id = ?");
        $stmt->execute([$completed, $code, $userId, $lessonId]);
    } else {
        // Добавляем новую
        $stmt = $pdo->prepare("INSERT INTO user_progress (user_id, lesson_id, completed, code, completed_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([$userId, $lessonId, $completed, $code]);
    }
    
    // Пересчитываем рейтинг (10 очков за каждый пройденный урок)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_progress WHERE user_id = ? AND completed = 1");
    $stmt->execute([$userId]);
    $completedCount = $stmt->fetchColumn();
    $newRating = $completedCount * 10;
    
    $stmt = $pdo->prepare("UPDATE users SET rating = ? WHERE id = ?");
    $stmt->execute([$newRating, $userId]);
    
    // Проверяем достижения
    $achievements = $pdo->query("SELECT * FROM achievements")->fetchAll();
    foreach ($achievements as $ach) {
        $shouldGet = false;
        
        if ($ach['condition_type'] == 'lesson') {
            if ($lessonId == $ach['condition_value'] && $completed == 1) {
                $shouldGet = true;
            }
        } elseif ($ach['condition_type'] == 'lessons') {
            if ($completedCount >= $ach['condition_value']) {
                $shouldGet = true;
            }
        }
        
        if ($shouldGet) {
            $stmt = $pdo->prepare("INSERT IGNORE INTO user_achievements (user_id, achievement_id) VALUES (?, ?)");
            $stmt->execute([$userId, $ach['id']]);
        }
    }
    
    echo json_encode(['success' => true, 'rating' => $newRating]);
    exit;
}

// ========== СОХРАНЕНИЕ РЕЗУЛЬТАТА ТЕСТА ==========
if ($action === 'save_test_result') {
    $data = json_decode(file_get_contents('php://input'), true);
    $userId = $data['user_id'];
    $testId = $data['test_id'];
    $score = $data['score'];
    $passed = $data['passed'] ? 1 : 0;
    
    $stmt = $pdo->prepare("INSERT INTO test_results (user_id, test_id, score, passed, test_date) VALUES (?, ?, ?, ?, NOW())");
    $stmt->execute([$userId, $testId, $score, $passed]);
    
    // Если тест пройден, добавляем очки к рейтингу
    if ($passed) {
        $stmt = $pdo->prepare("UPDATE users SET rating = rating + 25 WHERE id = ?");
        $stmt->execute([$userId]);
    }
    
    echo json_encode(['success' => true]);
    exit;
}

// ========== ПОЛУЧЕНИЕ ВСЕХ УРОКОВ ==========
if ($action === 'get_lessons') {
    $stmt = $pdo->query("SELECT * FROM lessons ORDER BY id");
    $lessons = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($lessons);
    exit;
}

// ========== ПОЛУЧЕНИЕ ТЕСТОВ ==========
if ($action === 'get_tests') {
    $stmt = $pdo->query("SELECT * FROM tests");
    $tests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($tests as &$test) {
        $stmt = $pdo->prepare("SELECT * FROM test_questions WHERE test_id = ?");
        $stmt->execute([$test['id']]);
        $test['questions'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    echo json_encode($tests);
    exit;
}

// ========== ПОЛУЧЕНИЕ ДОСТИЖЕНИЙ ==========
if ($action === 'get_achievements') {
    $stmt = $pdo->query("SELECT * FROM achievements");
    $achievements = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($achievements);
    exit;
}

// ========== ПОЛУЧЕНИЕ ИНФОРМАЦИИ ==========
if ($action === 'get_info') {
    $stmt = $pdo->query("SELECT * FROM info_materials");
    $info = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($info);
    exit;
}

// ========== ДЛЯ АДМИНА: ВСЕ ПОЛЬЗОВАТЕЛИ ==========
if ($action === 'get_all_users') {
    $stmt = $pdo->prepare("SELECT id, username, full_name, email, rating, level, join_date FROM users WHERE role = 'user'");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($users as &$user) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_progress WHERE user_id = ? AND completed = 1");
        $stmt->execute([$user['id']]);
        $user['lessons_completed'] = $stmt->fetchColumn();
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_achievements WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $user['achievements_count'] = $stmt->fetchColumn();
    }
    
    echo json_encode($users);
    exit;
}

// ========== ДЛЯ АДМИНА: СТАТИСТИКА ==========
if ($action === 'get_stats') {
    $totalUsers = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
    $totalLessons = $pdo->query("SELECT COUNT(*) FROM lessons")->fetchColumn();
    $totalCompleted = $pdo->query("SELECT COUNT(*) FROM user_progress WHERE completed = 1")->fetchColumn();
    $totalTests = $pdo->query("SELECT COUNT(*) FROM test_results WHERE passed = 1")->fetchColumn();
    $totalAchievements = $pdo->query("SELECT COUNT(*) FROM user_achievements")->fetchColumn();
    
    echo json_encode([
        'totalUsers' => $totalUsers,
        'totalLessons' => $totalLessons,
        'totalCompleted' => $totalCompleted,
        'totalTests' => $totalTests,
        'totalAchievements' => $totalAchievements
    ]);
    exit;
}

// ========== ДЛЯ АДМИНА: ПРОГРЕСС КОНКРЕТНОГО ПОЛЬЗОВАТЕЛЯ ==========
if ($action === 'get_user_progress') {
    $userId = $_GET['user_id'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT l.id, l.title, COALESCE(up.completed, 0) as completed 
                           FROM lessons l 
                           LEFT JOIN user_progress up ON l.id = up.lesson_id AND up.user_id = ?
                           ORDER BY l.id");
    $stmt->execute([$userId]);
    $progress = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($progress);
    exit;
}
// ========== ДЛЯ АДМИНА: ПРОГРЕСС КОНКРЕТНОГО ПОЛЬЗОВАТЕЛЯ ==========
if ($action === 'get_user_progress') {
    $userId = $_GET['user_id'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT l.id, l.title, COALESCE(up.completed, 0) as completed 
                           FROM lessons l 
                           LEFT JOIN user_progress up ON l.id = up.lesson_id AND up.user_id = ?
                           ORDER BY l.id");
    $stmt->execute([$userId]);
    $progress = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($progress);
    exit;
}

// ========== НОВЫЕ ФУНКЦИИ: КОММЕНТАРИИ И ПОДСКАЗКИ ==========

// ПОЛУЧЕНИЕ КОММЕНТАРИЕВ К УРОКУ
if ($action === 'get_comments') {
    $lesson_id = $_GET['lesson_id'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT * FROM comments WHERE lesson_id = ? ORDER BY created_at DESC");
    $stmt->execute([$lesson_id]);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($comments);
    exit;
}

// ДОБАВЛЕНИЕ КОММЕНТАРИЯ
if ($action === 'add_comment') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $user_id = $data['user_id'];
    $user_name = $data['user_name'];
    $lesson_id = $data['lesson_id'];
    $comment = $data['comment'];
    
    $stmt = $pdo->prepare("INSERT INTO comments (user_id, user_name, lesson_id, comment) VALUES (?, ?, ?, ?)");
    $result = $stmt->execute([$user_id, $user_name, $lesson_id, $comment]);
    
    echo json_encode(['success' => $result]);
    exit;
}

// ПОЛУЧЕНИЕ ПОДСКАЗКИ ПО ОШИБКЕ
if ($action === 'get_hint') {
    $lesson_id = $_GET['lesson_id'] ?? 0;
    $code = $_GET['code'] ?? '';
    
    $stmt = $pdo->prepare("SELECT * FROM hints WHERE lesson_id = ?");
    $stmt->execute([$lesson_id]);
    $hints = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $found_hint = null;
    foreach ($hints as $hint) {
        if (!empty($hint['error_pattern']) && strpos($code, $hint['error_pattern']) === false && strlen($code) > 5) {
            $found_hint = $hint['hint_text'];
            break;
        }
    }
    
    echo json_encode(['hint' => $found_hint]);
    exit;
}
// ========== ЗАКЛАДКИ ==========

// Получить закладки пользователя
if ($action === 'get_bookmarks') {
    $user_id = $_GET['user_id'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT lesson_id FROM bookmarks WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $bookmarks = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo json_encode(['success' => true, 'bookmarks' => $bookmarks]);
    exit;
}

// Добавить закладку
if ($action === 'add_bookmark') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $user_id = $data['user_id'];
    $lesson_id = $data['lesson_id'];
    
    $stmt = $pdo->prepare("INSERT IGNORE INTO bookmarks (user_id, lesson_id) VALUES (?, ?)");
    $result = $stmt->execute([$user_id, $lesson_id]);
    
    echo json_encode(['success' => $result]);
    exit;
}

// Удалить закладку
if ($action === 'remove_bookmark') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $user_id = $data['user_id'];
    $lesson_id = $data['lesson_id'];
    
    $stmt = $pdo->prepare("DELETE FROM bookmarks WHERE user_id = ? AND lesson_id = ?");
    $result = $stmt->execute([$user_id, $lesson_id]);
    
    echo json_encode(['success' => $result]);
    exit;
}

// Отправить сообщение в поддержку
if ($action === 'send_support_message') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $user_id = $data['user_id'];
    $user_name = $data['user_name'];
    $message = $data['message'];
    
    $stmt = $pdo->prepare("INSERT INTO support_messages (user_id, user_name, message) VALUES (?, ?, ?)");
    $result = $stmt->execute([$user_id, $user_name, $message]);
    
    echo json_encode(['success' => $result]);
    exit;
}

// Получить сообщения пользователя
if ($action === 'get_support_messages') {
    $user_id = $_GET['user_id'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT * FROM support_messages WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$user_id]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($messages);
    exit;
}

// Для админа: получить все сообщения
if ($action === 'admin_get_support_messages') {
    $stmt = $pdo->prepare("SELECT * FROM support_messages ORDER BY created_at DESC");
    $stmt->execute();
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($messages);
    exit;
}

// Для админа: ответить на сообщение
if ($action === 'admin_reply_message') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $message_id = $data['message_id'];
    $reply = $data['reply'];
    
    $stmt = $pdo->prepare("UPDATE support_messages SET reply = ?, status = 'replied', replied_at = NOW() WHERE id = ?");
    $result = $stmt->execute([$reply, $message_id]);
    
    echo json_encode(['success' => $result]);
    exit;
}
// ========== FAQ ==========
if ($action === 'get_faq') {
    $stmt = $pdo->query("SELECT * FROM faq ORDER BY id");
    $faq = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($faq);
    exit;
}

// ========== ТИКЕТЫ ==========
if ($action === 'create_ticket') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $user_id = $data['user_id'];
    $subject = $data['subject'];
    $message = $data['message'];
    $priority = $data['priority'] ?? 'medium';
    
    $stmt = $pdo->prepare("INSERT INTO tickets (user_id, subject, message, priority) VALUES (?, ?, ?, ?)");
    $result = $stmt->execute([$user_id, $subject, $message, $priority]);
    
    echo json_encode(['success' => $result]);
    exit;
}

if ($action === 'get_user_tickets') {
    $user_id = $_GET['user_id'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT * FROM tickets WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$user_id]);
    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($tickets);
    exit;
}

if ($action === 'get_ticket_replies') {
    $ticket_id = $_GET['ticket_id'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT * FROM ticket_replies WHERE ticket_id = ? ORDER BY created_at ASC");
    $stmt->execute([$ticket_id]);
    $replies = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($replies);
    exit;
}

if ($action === 'add_ticket_reply') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $ticket_id = $data['ticket_id'];
    $user_id = $data['user_id'];
    $user_name = $data['user_name'];
    $message = $data['message'];
    
    $stmt = $pdo->prepare("INSERT INTO ticket_replies (ticket_id, user_id, user_name, message) VALUES (?, ?, ?, ?)");
    $result = $stmt->execute([$ticket_id, $user_id, $user_name, $message]);
    
    // Обновляем статус тикета
    $stmt = $pdo->prepare("UPDATE tickets SET updated_at = NOW() WHERE id = ?");
    $stmt->execute([$ticket_id]);
    
    echo json_encode(['success' => $result]);
    exit;
}

// ========== ДЛЯ АДМИНА: ПОЛУЧИТЬ ВСЕ ТИКЕТЫ ==========
if ($action === 'admin_get_tickets') {
    $stmt = $pdo->prepare("
        SELECT t.*, u.full_name as user_name 
        FROM tickets t 
        JOIN users u ON t.user_id = u.id 
        ORDER BY 
            CASE t.status 
                WHEN 'open' THEN 1 
                WHEN 'in_progress' THEN 2 
                ELSE 3 
            END,
            t.created_at DESC
    ");
    $stmt->execute();
    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($tickets);
    exit;
}

// ========== ДЛЯ АДМИНА: ИЗМЕНИТЬ СТАТУС ТИКЕТА ==========
if ($action === 'admin_update_ticket_status') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $ticket_id = $data['ticket_id'];
    $status = $data['status'];
    
    $closed_at = $status === 'closed' ? 'NOW()' : 'NULL';
    $stmt = $pdo->prepare("UPDATE tickets SET status = ?, updated_at = NOW(), closed_at = " . ($closed_at === 'NOW()' ? 'NOW()' : 'NULL') . " WHERE id = ?");
    $stmt->execute([$status, $ticket_id]);
    
    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['error' => 'Неизвестное действие']);
?>