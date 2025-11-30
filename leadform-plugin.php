<?php
/*
Plugin Name: Lead Form Plugin
Description: Мини-плагин для формы лидов с отправкой на n8n
Version: 1.5
Author: Anna
*/

// Создаем шорткод [lead_form]
add_shortcode('lead_form', 'lead_form_shortcode');

function lead_form_shortcode() {
    ob_start();

    // Инициализация сессии
    if (!session_id()) session_start();

    ?>
    <style>
        .form-content {
            width: 100%;
            max-width: 500px;
            margin: 40px auto;
            padding: 0 15px;
            box-sizing: border-box;
        }
        #leadForm {
            display: flex;
            flex-direction: column;
            gap: 10px;
            padding: 20px;
            border: 1px solid #ccc;
            border-radius: 10px;
            background-color: #f9f9f9;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        #leadForm input, #leadForm textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #aaa;
            border-radius: 6px;
            font-size: 16px;
            box-sizing: border-box;
        }
        #leadForm input[type="submit"] {
            background-color: #0073aa;
            color: #fff;
            border: none;
            padding: 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            transition: background-color 0.3s ease;
        }
        #leadForm input[type="submit"]:hover {
            background-color: #005177;
        }
        .leadFormMessage {
            text-align: center;
            margin-top: 15px;
            font-weight: bold;
            padding: 10px;
            border-radius: 5px;
        }
        @media (max-width: 600px) {
            .form-content { max-width: 100%; }
        }
    </style>

    <div class="form-content">
        <form method="post" id="leadForm">
            <?php wp_nonce_field('lead_form_submit', 'lead_form_nonce'); ?>
            <input type="text" name="lead_name" placeholder="Имя" required>
            <input type="text" name="lead_last_name" placeholder="Фамилия" required>
            <input type="email" name="lead_email" placeholder="Email" required>
            <input type="text" name="lead_phone" placeholder="Телефон" required>
            <textarea name="lead_message" placeholder="Комментарий"></textarea>
            <input type="submit" name="lead_submit" value="Отправить">
        </form>
    </div>

    <?php

    if (isset($_POST['lead_submit'])) {

        // Проверка nonce
        if (!isset($_POST['lead_form_nonce']) || !wp_verify_nonce($_POST['lead_form_nonce'], 'lead_form_submit')) {
            wp_die('Ошибка проверки безопасности!');
        }

        // Получение и очистка данных
        $name = sanitize_text_field($_POST['lead_name'] ?? '');
        $lastName = sanitize_text_field($_POST['lead_last_name'] ?? '');
        $email = sanitize_email($_POST['lead_email'] ?? '');
        $phone = sanitize_text_field($_POST['lead_phone'] ?? '');
        $message = sanitize_textarea_field($_POST['lead_message'] ?? '');
        $errors = [];

        // Проверка обязательных полей
        if (empty($name)) $errors[] = 'Поле "Имя" обязательно.';
        if (empty($lastName)) $errors[] = 'Поле "Фамилия" обязательно.';
        if (empty($email) || !is_email($email)) $errors[] = 'Укажите корректный email.';

        // Проверка телефона (только цифры, минимум 10)
        $digits = preg_replace('/\D/', '', $phone);
        if (empty($phone) || strlen($digits) < 10) $errors[] = 'Укажите корректный телефон (минимум 10 цифр).';

        // Проверка дубликатов (email за 10 минут)
        if (!empty($email)) {
            $transient_key = 'lead_email_' . md5($email);
            if (get_transient($transient_key)) {
                $errors[] = 'Этот email уже был отправлен недавно.';
            } else {
                set_transient($transient_key, true, 10 * 60);
            }
        }

        // Если есть ошибки
        if (!empty($errors)) {
            $_SESSION['leadFormMessage'] = [
                'text' => implode('<br>', $errors),
                'color' => 'red'
            ];
            wp_redirect(esc_url_raw($_SERVER['REQUEST_URI']));
            exit;
        }

        // Отправка на n8n
        $webhook_url = 'https://admin72.app.n8n.cloud/webhook/a3ddaa05-ff50-446d-bc12-d2b71351fc6a';
        $response = wp_remote_post($webhook_url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Api-Key' => '1f71da639265868dd36ef05d33fbd501'
            ],
            'body' => json_encode([
                'firstName' => $name,
                'lastName' => $lastName,
                'emailAddress' => $email,
                'phoneWork' => $phone,
                'description' => $message,
                'source' => 'Website',
                'createdAt' => gmdate('Y-m-d\TH:i:s\Z')
            ], JSON_UNESCAPED_UNICODE),
            'timeout' => 30
        ]);

        // Обработка ответа
        if (is_wp_error($response)) {
            error_log('Lead form error: ' . $response->get_error_message());
            $msg_text = 'Ошибка соединения: ' . esc_html($response->get_error_message());
            $msg_color = 'red';
        } else {
            $code = wp_remote_retrieve_response_code($response);
            if ($code >= 200 && $code < 300) {
                $msg_text = 'Форма успешно отправлена!';
                $msg_color = 'green';
            } else {
                $body = wp_remote_retrieve_body($response);
                $msg_text = "Ошибка сервера n8n (Код $code): " . esc_html(substr($body,0,200));
                $msg_color = 'red';
            }
        }

        $_SESSION['leadFormMessage'] = [
            'text' => $msg_text,
            'color' => $msg_color
        ];
        wp_redirect(esc_url_raw($_SERVER['REQUEST_URI']));
        exit;
    }

    // Показываем сообщение
    if (!empty($_SESSION['leadFormMessage'])) {
        $msg = $_SESSION['leadFormMessage'];
        echo "<p class='leadFormMessage' style='color: {$msg['color']}; border:1px solid {$msg['color']};'>{$msg['text']}</p>";
        unset($_SESSION['leadFormMessage']);
        ?>
        <script>
            setTimeout(() => {
                const msg = document.querySelector('.leadFormMessage');
                if(msg) msg.remove();
            }, 5000);
        </script>
        <?php
    }

    return ob_get_clean();
}
