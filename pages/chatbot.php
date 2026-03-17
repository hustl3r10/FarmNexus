<?php
// pages/chatbot.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) { die("Access Denied"); }

$user_id = $_SESSION['user_id'];
$user_location = '';
$host = 'localhost'; $db = 'agrosafe_db'; $u = 'root'; $p = '';
$pdo = null;

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $u, $p);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt = $pdo->prepare("SELECT location FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user_data) {
        $user_location = $user_data['location'] ?? '';
    }
} catch (PDOException $e) {
    $pdo = null;
}

if (!defined('OPENAI_API_KEY')) {
    define('OPENAI_API_KEY', getenv('OPENAI_API_KEY') ?: '');
}

function getAIChatResponse($message, $location = '', $history = []) {
    if (OPENAI_API_KEY === '') {
        return null;
    }

    $messages = [
        [
            'role' => 'system',
            'content' => 'You are FarmNexus AI, a real-time agricultural assistant for Filipino farmers. Give practical, accurate, concise answers focused on crops, pests, disease, weather, irrigation, soil, farm operations, and farm economics. Use plain language. If relevant, use short bullet points. If the user location is provided, adapt the advice to that location. Do not invent field measurements or live data that were not provided.'
        ]
    ];

    if ($location !== '') {
        $messages[] = [
            'role' => 'system',
            'content' => 'User farming location: ' . $location
        ];
    }

    foreach ($history as $entry) {
        if (!empty($entry['user_message'])) {
            $messages[] = ['role' => 'user', 'content' => $entry['user_message']];
        }
        if (!empty($entry['bot_response'])) {
            $messages[] = ['role' => 'assistant', 'content' => $entry['bot_response']];
        }
    }

    $messages[] = ['role' => 'user', 'content' => $message];

    $payload = [
        'model' => 'gpt-4o-mini',
        'messages' => $messages,
        'temperature' => 0.4,
        'max_tokens' => 500
    ];

    $ch = curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . OPENAI_API_KEY
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || !$response) {
        return null;
    }

    $decoded = json_decode($response, true);
    return trim($decoded['choices'][0]['message']['content'] ?? '');
}

$conversation = [];
if ($pdo) {
    try {
        // Always clear prior messages so each visit starts a fresh conversation.
        $stmt = $pdo->prepare("DELETE FROM chatbot_history WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $conversation = [];
    } catch (Exception $e) {
        $conversation = [];
    }
}
?>

<style>
    :root {
        --primary-gradient: linear-gradient(130deg, #0a2239 0%, #0f4c5c 50%, #1f7a8c 100%);
        --glass-surface: rgba(255, 255, 255, 0.9);
        --radius-lg: 24px;
        --radius-md: 16px;
        --accent-glow: 0 16px 40px rgba(15, 76, 92, 0.35);
        --chat-bg: radial-gradient(circle at 10% 10%, #e8f7f6 0%, #f7faf9 45%, #f4f7f8 100%);
        --user-msg: linear-gradient(135deg, #0f4c5c 0%, #1f7a8c 100%);
        --bot-msg: #ffffff;
        --accent-lime: #7bd389;
        --text-ink: #173042;
        --line-soft: rgba(15, 76, 92, 0.12);
    }

    .hero-chatbot,
    .chat-container,
    .chat-input-area,
    .message-content,
    .form-control-custom,
    .suggestion-btn,
    .typing-indicator {
        font-family: 'Plus Jakarta Sans', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    .animate-fade-in { animation: fadeInUp 0.7s cubic-bezier(0.16, 1, 0.3, 1); }
    @keyframes fadeInUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

    .container-fluid.animate-fade-in {
        position: relative;
        isolation: isolate;
    }

    .container-fluid.animate-fade-in::before,
    .container-fluid.animate-fade-in::after {
        content: '';
        position: absolute;
        border-radius: 999px;
        pointer-events: none;
        z-index: -1;
        filter: blur(4px);
    }

    .container-fluid.animate-fade-in::before {
        width: 260px;
        height: 260px;
        top: -40px;
        left: -30px;
        background: radial-gradient(circle, rgba(123, 211, 137, 0.28) 0%, rgba(123, 211, 137, 0) 70%);
    }

    .container-fluid.animate-fade-in::after {
        width: 320px;
        height: 320px;
        bottom: 90px;
        right: -70px;
        background: radial-gradient(circle, rgba(31, 122, 140, 0.26) 0%, rgba(31, 122, 140, 0) 72%);
    }

    .hero-chatbot {
        background: var(--primary-gradient);
        border-radius: var(--radius-lg);
        color: white;
        padding: 2.5rem;
        position: relative;
        overflow: hidden;
        margin-bottom: 2.5rem;
        box-shadow: var(--accent-glow);
        border: 1px solid rgba(255, 255, 255, 0.22);
    }

    .hero-chatbot::before,
    .hero-chatbot::after {
        content: '';
        position: absolute;
        border-radius: 999px;
        pointer-events: none;
    }

    .hero-chatbot::before {
        width: 200px;
        height: 200px;
        top: -90px;
        right: 8%;
        background: radial-gradient(circle, rgba(255, 255, 255, 0.25) 0%, rgba(255, 255, 255, 0) 75%);
    }

    .hero-chatbot::after {
        width: 260px;
        height: 260px;
        bottom: -140px;
        left: -60px;
        background: radial-gradient(circle, rgba(123, 211, 137, 0.32) 0%, rgba(123, 211, 137, 0) 72%);
    }

    .hero-pattern {
        position: absolute;
        top: -20%;
        right: -3%;
        opacity: 0.16;
        font-size: 19rem;
        transform: rotate(-15deg);
    }

    .hero-kpis {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem;
        margin-top: 1rem;
    }

    .hero-kpi-pill {
        border: 1px solid rgba(255, 255, 255, 0.3);
        background: rgba(255, 255, 255, 0.14);
        color: #f4fffb;
        border-radius: 999px;
        padding: 0.38rem 0.85rem;
        font-size: 0.88rem;
        font-weight: 600;
        backdrop-filter: blur(8px);
    }

    .chat-container {
        background: var(--glass-surface);
        border: 1px solid var(--line-soft);
        border-radius: var(--radius-lg);
        height: 600px;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: 0 14px 28px rgba(19, 48, 66, 0.08), 0 4px 14px rgba(19, 48, 66, 0.06);
    }

    .chat-messages {
        flex: 1;
        padding: 1.75rem;
        overflow-y: auto;
        background: var(--chat-bg);
        border-radius: var(--radius-lg) var(--radius-lg) 0 0;
    }

    .chat-messages::-webkit-scrollbar {
        width: 10px;
    }

    .chat-messages::-webkit-scrollbar-thumb {
        background: linear-gradient(180deg, rgba(15, 76, 92, 0.35), rgba(123, 211, 137, 0.45));
        border-radius: 10px;
    }

    .message {
        margin-bottom: 1.1rem;
        display: flex;
        align-items: flex-start;
        gap: 0.25rem;
    }

    .message.user {
        justify-content: flex-end;
    }

    .message-content {
        max-width: 74%;
        padding: 0.9rem 1.1rem;
        border-radius: 19px;
        font-size: 1.02rem;
        line-height: 1.62;
        letter-spacing: 0.01em;
        position: relative;
        backdrop-filter: blur(4px);
    }

    .message.user .message-content {
        background: var(--user-msg);
        color: white;
        border-bottom-right-radius: 6px;
        box-shadow: 0 8px 20px rgba(15, 76, 92, 0.25);
    }

    .message.bot .message-content {
        background: var(--bot-msg);
        color: var(--text-ink);
        border-bottom-left-radius: 6px;
        border: 1px solid rgba(15, 76, 92, 0.09);
        box-shadow: 0 5px 16px rgba(0, 0, 0, 0.07);
    }

    .message-avatar {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 0.5rem;
        font-size: 0.8rem;
        flex-shrink: 0;
    }

    .message.user .message-avatar {
        background: linear-gradient(140deg, #0f4c5c 0%, #145f73 100%);
        color: white;
        order: 2;
        box-shadow: 0 8px 16px rgba(15, 76, 92, 0.22);
    }

    .message.bot .message-avatar {
        background: linear-gradient(140deg, #7bd389 0%, #5cbc96 100%);
        color: #0d2f3f;
        box-shadow: 0 8px 16px rgba(92, 188, 150, 0.24);
    }

    .chat-input-area {
        padding: 1.2rem 1.3rem 1.3rem;
        background: linear-gradient(180deg, rgba(255, 255, 255, 0.96) 0%, rgba(242, 249, 247, 0.95) 100%);
        border-top: 1px solid rgba(15, 76, 92, 0.08);
        border-radius: 0 0 var(--radius-lg) var(--radius-lg);
    }

    .input-group-custom {
        display: flex;
        gap: 0.7rem;
        align-items: center;
    }

    .form-control-custom {
        border: 1.6px solid rgba(15, 76, 92, 0.16);
        border-radius: 999px;
        padding: 0.82rem 1.2rem;
        font-size: 1rem;
        line-height: 1.45;
        flex: 1;
        transition: all 0.3s ease;
        background: rgba(255, 255, 255, 0.98);
    }

    .form-control-custom:focus {
        border-color: #1f7a8c;
        box-shadow: 0 0 0 0.22rem rgba(31, 122, 140, 0.2);
        outline: none;
    }

    .btn-send {
        background: linear-gradient(145deg, #0f4c5c 0%, #1f7a8c 100%);
        border: none;
        border-radius: 50%;
        width: 50px;
        height: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        transition: all 0.28s ease;
        box-shadow: 0 10px 18px rgba(15, 76, 92, 0.25);
    }

    .btn-send:hover {
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 14px 22px rgba(15, 76, 92, 0.33);
    }

    .btn-send:disabled,
    .form-control-custom:disabled {
        opacity: 0.65;
        cursor: not-allowed;
    }

    .typing-indicator {
        display: none;
        margin: 0 1.3rem;
        padding: 0.45rem 0.9rem;
        color: #0f4c5c;
        font-style: italic;
        font-size: 0.95rem;
        font-weight: 500;
        background: rgba(123, 211, 137, 0.14);
        border: 1px solid rgba(123, 211, 137, 0.4);
        border-radius: 999px;
        align-self: flex-start;
    }

    .typing-indicator.show {
        display: block;
    }

    .quick-suggestions {
        margin-top: 0.9rem;
        display: flex;
        flex-wrap: wrap;
        gap: 0.45rem;
    }

    .suggestion-btn {
        background: rgba(15, 76, 92, 0.08);
        border: 1px solid rgba(15, 76, 92, 0.2);
        color: #0f4c5c;
        padding: 0.44rem 0.88rem;
        border-radius: 999px;
        cursor: pointer;
        transition: all 0.24s ease;
        font-size: 0.93rem;
        font-weight: 600;
    }

    .suggestion-btn:hover {
        background: rgba(123, 211, 137, 0.24);
        border-color: rgba(92, 188, 150, 0.55);
        transform: translateY(-1px) scale(1.01);
    }

    @media (max-width: 992px) {
        .hero-chatbot {
            padding: 1.9rem;
        }

        .hero-pattern {
            font-size: 14rem;
            right: -12%;
            top: -18%;
        }

        .chat-container {
            height: 560px;
        }

        .message-content {
            max-width: 84%;
        }
    }

    @media (max-width: 576px) {
        .hero-chatbot {
            margin-bottom: 1.3rem;
            padding: 1.4rem;
        }

        .hero-kpis {
            gap: 0.42rem;
        }

        .hero-kpi-pill {
            font-size: 0.8rem;
            padding: 0.33rem 0.66rem;
        }

        .chat-container {
            height: 76vh;
            min-height: 460px;
        }

        .chat-messages {
            padding: 1rem;
        }

        .chat-input-area {
            padding: 0.9rem;
        }

        .message-avatar {
            width: 34px;
            height: 34px;
            margin: 0 0.35rem;
        }

        .message-content {
            max-width: 88%;
            padding: 0.78rem 0.95rem;
            font-size: 0.97rem;
            line-height: 1.58;
        }

        .btn-send {
            width: 46px;
            height: 46px;
        }
    }
</style>

<div class="container-fluid px-0 animate-fade-in">

    <div class="hero-chatbot">
        <i class="fas fa-robot hero-pattern"></i>
        <div class="position-relative" style="z-index: 2;">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="d-flex align-items-center">
                    <span class="badge bg-white text-success bg-opacity-25 border border-white border-opacity-25 px-3 py-1 rounded-pill me-2">
                        <i class="fas fa-brain me-1"></i> AI Powered
                    </span>
                    <small class="opacity-75">Online 24/7</small>
                </div>
                <div class="bg-white bg-opacity-25 rounded-pill px-3 py-1 d-inline-flex align-items-center">
                    <span class="badge bg-white text-success rounded-circle p-1 me-2 animate-pulse"><i class="fas fa-circle" style="font-size:0.5rem"></i></span>
                    <span class="text-white small fw-bold">AI Active</span>
                </div>
            </div>
            <h1 class="fw-bold mb-1 display-5">AI Farming Assistant</h1>
            <p class="mb-0 opacity-90 fs-5">Get instant answers to your farming questions.</p>
            <div class="hero-kpis">
                <span class="hero-kpi-pill"><i class="fas fa-bolt me-1"></i> Real-time AI replies</span>
                <span class="hero-kpi-pill"><i class="fas fa-leaf me-1"></i> Crop-specific guidance</span>
                <span class="hero-kpi-pill"><i class="fas fa-cloud-sun-rain me-1"></i> Weather-aware tips</span>
            </div>
        </div>
    </div>

    <div class="chat-container">
        <div class="chat-messages" id="chatMessages">
            <!-- Load conversation history -->
            <?php foreach ($conversation as $msg): ?>
            <div class="message user">
                <div class="message-avatar">
                    <i class="fas fa-user"></i>
                </div>
                <div class="message-content">
                    <?php echo htmlspecialchars($msg['user_message']); ?>
                </div>
            </div>
            <div class="message bot">
                <div class="message-avatar">
                    <i class="fas fa-robot"></i>
                </div>
                <div class="message-content">
                    <strong>FarmBot AI</strong><br>
                    <?php echo nl2br(htmlspecialchars($msg['bot_response'])); ?>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Welcome message if no history -->
            <?php if (empty($conversation)): ?>
            <div class="message bot">
                <div class="message-avatar">
                    <i class="fas fa-robot"></i>
                </div>
                <div class="message-content">
                    <strong>FarmBot AI</strong><br>
                    Hello! I'm your AI farming assistant. I can help you with:
                    <ul style="margin: 0.5rem 0; padding-left: 1.2rem;">
                        <li>Crop disease identification</li>
                        <li>Farming best practices</li>
                        <li>Weather-based recommendations</li>
                        <li>Pest control advice</li>
                        <li>Market insights</li>
                    </ul>
                    <?php if ($user_location): ?>
                        I see you're farming in <strong><?php echo htmlspecialchars($user_location); ?></strong> - I'll tailor my advice accordingly!
                    <?php endif; ?>
                    What would you like to know?
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="typing-indicator" id="typingIndicator">
            <i class="fas fa-circle"></i> FarmBot is typing...
        </div>

        <div class="chat-input-area">
            <form id="chatForm" class="input-group-custom">
                <input type="text" class="form-control-custom" id="messageInput" placeholder="Ask me anything about farming..." autocomplete="off">
                <button type="submit" class="btn-send">
                    <i class="fas fa-paper-plane"></i>
                </button>
            </form>

            <div class="quick-suggestions">
                <button class="suggestion-btn" onclick="sendSuggestion('What are common rice diseases in my area?')">Rice diseases</button>
                <button class="suggestion-btn" onclick="sendSuggestion('How to prevent fungal infections?')">Prevent fungus</button>
                <button class="suggestion-btn" onclick="sendSuggestion('Best time to apply pesticides?')">Pesticide timing</button>
                <button class="suggestion-btn" onclick="sendSuggestion('Weather impact on crop yield')">Weather effects</button>
            </div>
        </div>
    </div>
</div>

<script>
let chatMessages = document.getElementById('chatMessages');
let messageInput = document.getElementById('messageInput');
let chatForm = document.getElementById('chatForm');
let typingIndicator = document.getElementById('typingIndicator');
let sendButton = chatForm.querySelector('button[type="submit"]');

function sendSuggestion(text) {
    messageInput.value = text;
    chatForm.dispatchEvent(new Event('submit'));
}

function escapeHtml(value) {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function addMessage(content, isUser = false) {
    const messageDiv = document.createElement('div');
    messageDiv.className = `message ${isUser ? 'user' : 'bot'}`;

    const avatarDiv = document.createElement('div');
    avatarDiv.className = 'message-avatar';
    avatarDiv.innerHTML = isUser ? '<i class="fas fa-user"></i>' : '<i class="fas fa-robot"></i>';

    const contentDiv = document.createElement('div');
    contentDiv.className = 'message-content';
    if (!isUser) {
        contentDiv.innerHTML = `<strong>FarmBot AI</strong><br>${content.replace(/\n/g, '<br>')}`;
    } else {
        contentDiv.textContent = content;
    }

    messageDiv.appendChild(isUser ? contentDiv : avatarDiv);
    messageDiv.appendChild(isUser ? avatarDiv : contentDiv);

    chatMessages.appendChild(messageDiv);
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

function showTypingIndicator() {
    typingIndicator.classList.add('show');
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

function hideTypingIndicator() {
    typingIndicator.classList.remove('show');
}

function setChatEnabled(enabled) {
    messageInput.disabled = !enabled;
    sendButton.disabled = !enabled;
}

function createStreamingBotMessage() {
    const messageDiv = document.createElement('div');
    messageDiv.className = 'message bot';

    const avatarDiv = document.createElement('div');
    avatarDiv.className = 'message-avatar';
    avatarDiv.innerHTML = '<i class="fas fa-robot"></i>';

    const contentDiv = document.createElement('div');
    contentDiv.className = 'message-content';
    contentDiv.innerHTML = '<strong>FarmBot AI</strong><br><span class="bot-stream-text"></span>';

    messageDiv.appendChild(avatarDiv);
    messageDiv.appendChild(contentDiv);

    chatMessages.appendChild(messageDiv);
    chatMessages.scrollTop = chatMessages.scrollHeight;

    return contentDiv.querySelector('.bot-stream-text');
}

chatForm.addEventListener('submit', async function(e) {
    e.preventDefault();
    const message = messageInput.value.trim();
    if (!message) return;

    // Add user message
    addMessage(message, true);
    messageInput.value = '';
    setChatEnabled(false);

    // Show typing indicator
    showTypingIndicator();

    const botTextNode = createStreamingBotMessage();
    let streamedText = '';

    try {
        const response = await fetch('<?php echo rtrim(dirname($_SERVER["SCRIPT_NAME"]), "/"); ?>/includes/chatbot_stream.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            credentials: 'include',
            body: 'message=' + encodeURIComponent(message)
        });

        if (!response.ok || !response.body) {
            throw new Error('Network response was not ok: ' + response.status);
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';

        while (true) {
            const { value, done } = await reader.read();
            if (done) break;

            buffer += decoder.decode(value, { stream: true });
            const lines = buffer.split('\n');
            buffer = lines.pop() || '';

            for (const line of lines) {
                const trimmed = line.trim();
                if (!trimmed) continue;

                let eventData;
                try {
                    eventData = JSON.parse(trimmed);
                } catch (parseError) {
                    continue;
                }

                if (eventData.type === 'delta') {
                    hideTypingIndicator();
                    streamedText += eventData.content || '';
                    botTextNode.innerHTML = escapeHtml(streamedText).replace(/\n/g, '<br>');
                    chatMessages.scrollTop = chatMessages.scrollHeight;
                } else if (eventData.type === 'error') {
                    hideTypingIndicator();
                    botTextNode.textContent = 'Sorry, I encountered an error: ' + (eventData.error || 'Unknown error');
                    setChatEnabled(true);
                    return;
                }
            }
        }

        if (!streamedText) {
            botTextNode.textContent = 'Sorry, I did not receive a response. Please try again.';
        }
    } catch (error) {
        console.error('Streaming Error:', error);
        botTextNode.textContent = 'Sorry, I\'m having trouble connecting to the server. Please check your internet connection and try again.';
    } finally {
        hideTypingIndicator();
        setChatEnabled(true);
        messageInput.focus();
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }
});

// Allow Enter to send message
messageInput.addEventListener('keypress', function(e) {
    if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        chatForm.dispatchEvent(new Event('submit'));
    }
});

// Auto-scroll to bottom on load
chatMessages.scrollTop = chatMessages.scrollHeight;
</script>