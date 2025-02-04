<?php

/**
 * Local demo only. A link preview, refresh or cross-site form must not start a payment operation.
 */
function confirmExampleOperation(string $operation, string $label): void
{
    header('Cache-Control: no-store');
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method !== 'GET' && $method !== 'POST') {
        header('Allow: GET, POST');
        http_response_code(405);
        exit;
    }

    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_httponly' => 1,
    ])) {
        http_response_code(500);
        exit('Could not start the demo session.');
    }

    $token = $_SESSION['uniteller_example'][$operation] ?? null;
    if ($method === 'POST') {
        $submitted = $_POST['confirm_token'] ?? null;
        if (!is_string($token) || !is_string($submitted) || !hash_equals($token, $submitted)) {
            session_write_close();
            http_response_code(403);
            exit('Confirmation missing or expired. Open the example again.');
        }

        unset($_SESSION['uniteller_example'][$operation]);
        session_write_close();
        return;
    }

    $token = $token ?? bin2hex(random_bytes(32));
    $_SESSION['uniteller_example'][$operation] = $token;
    session_write_close();
    header('Content-Type: text/html; charset=UTF-8');
    $label = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $token = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!doctype html>
<html lang="en">
<meta charset="UTF-8">
<title>Confirm test operation</title>
<h1>{$label}</h1>
<p>Use only a test shop. Check the amount and order details in the script and credentials.php before continuing.</p>
<form method="post">
    <input type="hidden" name="confirm_token" value="{$token}">
    <button type="submit">Run test operation</button>
</form>
</html>
HTML;
    exit;
}
