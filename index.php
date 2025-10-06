<?php
// Bot configuration
$bot_token = getenv('BOT_TOKEN') ?: 'Place_Your_Token_Here';
define('BOT_TOKEN', $bot_token);
define('API_URL', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');
define('USERS_FILE', 'users.json');
define('ERROR_LOG', 'error.log');
define('WEBHOOK_URL', getenv('RENDER_EXTERNAL_URL') ?: 'https://your-app-name.onrender.com');

// Initialize bot with webhook
function initializeWebhook() {
    try {
        $webhook_url = WEBHOOK_URL;
        $result = file_get_contents(API_URL . 'setWebhook?url=' . urlencode($webhook_url));
        logError("Webhook set: " . $result);
        return true;
    } catch (Exception $e) {
        logError("Webhook setup failed: " . $e->getMessage());
        return false;
    }
}

// Error logging
function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(ERROR_LOG, "[$timestamp] $message\n", FILE_APPEND | LOCK_EX);
}

// Data management
function loadUsers() {
    try {
        if (!file_exists(USERS_FILE)) {
            file_put_contents(USERS_FILE, json_encode([]), LOCK_EX);
            chmod(USERS_FILE, 0664);
        }
        $data = file_get_contents(USERS_FILE);
        return json_decode($data, true) ?: [];
    } catch (Exception $e) {
        logError("Load users failed: " . $e->getMessage());
        return [];
    }
}

function saveUsers($users) {
    try {
        file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT), LOCK_EX);
        chmod(USERS_FILE, 0664);
        return true;
    } catch (Exception $e) {
        logError("Save users failed: " . $e->getMessage());
        return false;
    }
}

// Message sending with inline keyboard
function sendMessage($chat_id, $text, $keyboard = null) {
    try {
        $params = [
            'chat_id' => $chat_id,
            'text' => $text,
            'parse_mode' => 'HTML'
        ];
        
        if ($keyboard) {
            $params['reply_markup'] = json_encode([
                'inline_keyboard' => $keyboard
            ]);
        }
        
        $url = API_URL . 'sendMessage';
        $options = [
            'http' => [
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                'content' => http_build_query($params)
            ]
        ];
        $context = stream_context_create($options);
        file_get_contents($url, false, $context);
        return true;
    } catch (Exception $e) {
        logError("Send message failed: " . $e->getMessage());
        return false;
    }
}

// Answer callback query
function answerCallbackQuery($callback_query_id, $text = '') {
    try {
        $params = [
            'callback_query_id' => $callback_query_id,
            'text' => $text
        ];
        
        $url = API_URL . 'answerCallbackQuery';
        $options = [
            'http' => [
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                'content' => http_build_query($params)
            ]
        ];
        $context = stream_context_create($options);
        file_get_contents($url, false, $context);
        return true;
    } catch (Exception $e) {
        logError("Answer callback failed: " . $e->getMessage());
        return false;
    }
}

// Main keyboard
function getMainKeyboard() {
    return [
        [['text' => '💰 Earn', 'callback_data' => 'earn'], ['text' => '💳 Balance', 'callback_data' => 'balance']],
        [['text' => '🏆 Leaderboard', 'callback_data' => 'leaderboard'], ['text' => '👥 Referrals', 'callback_data' => 'referrals']],
        [['text' => '🏧 Withdraw', 'callback_data' => 'withdraw'], ['text' => '❓ Help', 'callback_data' => 'help']]
    ];
}

// Process commands and callbacks
function processUpdate($update) {
    $users = loadUsers();
    
    if (isset($update['message'])) {
        $chat_id = $update['message']['chat']['id'];
        $text = trim($update['message']['text'] ?? '');
        
        // Create new user if doesn't exist
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null
            ];
        }
        
        if (strpos($text, '/start') === 0) {
            $ref = explode(' ', $text)[1] ?? null;
            if ($ref && !$users[$chat_id]['referred_by']) {
                foreach ($users as $id => $user) {
                    if ($user['ref_code'] === $ref && $id != $chat_id) {
                        $users[$chat_id]['referred_by'] = $id;
                        $users[$id]['referrals']++;
                        $users[$id]['balance'] += 50; // Referral bonus
                        sendMessage($id, "🎉 New referral! +50 points bonus!");
                        break;
                    }
                }
            }
            
            $msg = "Welcome to Earning Bot!\nEarn points, invite friends, and withdraw your earnings!\nYour referral code: <b>{$users[$chat_id]['ref_code']}</b>";
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
        
    } elseif (isset($update['callback_query'])) {
        $callback_query = $update['callback_query'];
        $chat_id = $callback_query['message']['chat']['id'];
        $data = $callback_query['data'];
        $callback_id = $callback_query['id'];
        
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null
            ];
        }
        
        // Handle callback data
        switch ($data) {
            case 'earn':
                $cooldown = 3600; // 1 hour
                $now = time();
                if ($now - $users[$chat_id]['last_earn'] >= $cooldown) {
                    $earned = rand(5, 15);
                    $users[$chat_id]['balance'] += $earned;
                    $users[$chat_id]['last_earn'] = $now;
                    $message = "🎉 You earned {$earned} points! Come back in 1 hour for more.";
                } else {
                    $remaining = $cooldown - ($now - $users[$chat_id]['last_earn']);
                    $minutes = ceil($remaining / 60);
                    $message = "⏰ Please wait {$minutes} minutes before earning again.";
                }
                answerCallbackQuery($callback_id, $message);
                break;
                
            case 'balance':
                $message = "💰 Your balance: <b>{$users[$chat_id]['balance']}</b> points";
                answerCallbackQuery($callback_id, $message);
                break;
                
            case 'leaderboard':
                // Sort users by balance
                uasort($users, function($a, $b) {
                    return $b['balance'] - $a['balance'];
                });
                
                $leaderboard = "🏆 <b>Top 10 Users:</b>\n";
                $count = 0;
                foreach ($users as $id => $user) {
                    if ($count >= 10) break;
                    $leaderboard .= ($count + 1) . ". User: {$user['balance']} points\n";
                    $count++;
                }
                sendMessage($chat_id, $leaderboard);
                answerCallbackQuery($callback_id);
                break;
                
            case 'referrals':
                $ref_link = "https://t.me/" . explode(':', BOT_TOKEN)[0] . "?start={$users[$chat_id]['ref_code']}";
                $message = "👥 Your referrals: <b>{$users[$chat_id]['referrals']}</b>\n";
                $message .= "Your referral link:\n<code>{$ref_link}</code>";
                sendMessage($chat_id, $message);
                answerCallbackQuery($callback_id);
                break;
                
            case 'withdraw':
                $min_withdraw = 100;
                if ($users[$chat_id]['balance'] >= $min_withdraw) {
                    $message = "🏧 Withdrawal processing...\nMinimum: {$min_withdraw} points\nContact admin for withdrawal.";
                } else {
                    $needed = $min_withdraw - $users[$chat_id]['balance'];
                    $message = "❌ You need {$needed} more points to withdraw (min: {$min_withdraw})";
                }
                answerCallbackQuery($callback_id, $message);
                break;
                
            case 'help':
                $message = "❓ <b>Help Guide</b>\n\n";
                $message .= "💰 <b>Earn</b>: Get points every hour\n";
                $message .= "💳 <b>Balance</b>: Check your points\n";
                $message .= "🏆 <b>Leaderboard</b>: See top users\n";
                $message .= "👥 <b>Referrals</b>: Invite friends for bonuses\n";
                $message .= "🏧 <b>Withdraw</b>: Convert points (min: 100)\n\n";
                $message .= "Invite friends using your referral link!";
                sendMessage($chat_id, $message);
                answerCallbackQuery($callback_id);
                break;
        }
    }
    
    // Save users data
    saveUsers($users);
}

// Main webhook handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $update = json_decode($input, true);
    
    if ($update) {
        // Initialize webhook on first request
        if (!file_exists('webhook_initialized.txt')) {
            initializeWebhook();
            file_put_contents('webhook_initialized.txt', '1');
        }
        
        processUpdate($update);
    }
    
    http_response_code(200);
    echo 'OK';
} else {
    // For health checks and manual setup
    if (!file_exists('webhook_initialized.txt')) {
        initializeWebhook();
        file_put_contents('webhook_initialized.txt', '1');
    }
    http_response_code(200);
    echo 'Telegram Bot is running!';
}
?>