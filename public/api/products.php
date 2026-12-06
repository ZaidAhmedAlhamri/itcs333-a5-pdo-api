<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/db.php';

function respond(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);

    return is_array($data) ? $data : [];
}

function validateProduct(array $data): array
{
    $errors = [];

    if (!isset($data['name']) ||
        !is_string($data['name']) ||
        trim($data['name']) === '' ||
        mb_strlen(trim($data['name'])) > 100) {
        $errors['name'] = 'required, 1-100 characters';
    }

    if (!array_key_exists('price', $data) ||
        !is_numeric($data['price']) ||
        !is_finite((float)$data['price']) ||
        (float)$data['price'] < 0) {
        $errors['price'] = 'must be a number >= 0';
    }

    if (array_key_exists('stock', $data) &&
        filter_var($data['stock'], FILTER_VALIDATE_INT) === false) {
        $errors['stock'] = 'must be an integer >= 0';
    } elseif (array_key_exists('stock', $data) &&
        (int)$data['stock'] < 0) {
        $errors['stock'] = 'must be an integer >= 0';
    }

    return $errors;
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            $stmt = $pdo->prepare(
                'SELECT id, name, price, stock FROM products WHERE id = ?'
            );
            $stmt->execute([$_GET['id']]);
            $product = $stmt->fetch();

            if (!$product) {
                respond(404, ['error' => 'not found']);
            }

            respond(200, $product);
        }

        $stmt = $pdo->prepare(
            'SELECT id, name, price, stock FROM products ORDER BY id'
        );
        $stmt->execute();

        respond(200, $stmt->fetchAll());
    }

    if ($method === 'POST') {
        $data = getJsonBody();
        $errors = validateProduct($data);

        if ($errors) {
            respond(422, [
                'error' => 'validation',
                'fields' => $errors
            ]);
        }

        $name = trim($data['name']);
        $price = (float)$data['price'];
        $stock = isset($data['stock']) ? (int)$data['stock'] : 0;

        $stmt = $pdo->prepare(
            'INSERT INTO products (name, price, stock) VALUES (?, ?, ?)'
        );
        $stmt->execute([$name, $price, $stock]);

        $id = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'SELECT id, name, price, stock FROM products WHERE id = ?'
        );
        $stmt->execute([$id]);

        respond(201, $stmt->fetch());
    }

    if ($method === 'PUT') {
        if (!isset($_GET['id'])) {
            respond(404, ['error' => 'not found']);
        }

        $data = getJsonBody();
        $errors = validateProduct($data);

        if ($errors) {
            respond(422, [
                'error' => 'validation',
                'fields' => $errors
            ]);
        }

        $id = $_GET['id'];

        $stmt = $pdo->prepare('SELECT id FROM products WHERE id = ?');
        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            respond(404, ['error' => 'not found']);
        }

        $name = trim($data['name']);
        $price = (float)$data['price'];
        $stock = isset($data['stock']) ? (int)$data['stock'] : 0;

        $stmt = $pdo->prepare(
            'UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?'
        );
        $stmt->execute([$name, $price, $stock, $id]);

        $stmt = $pdo->prepare(
            'SELECT id, name, price, stock FROM products WHERE id = ?'
        );
        $stmt->execute([$id]);

        respond(200, $stmt->fetch());
    }

    if ($method === 'DELETE') {
        if (!isset($_GET['id'])) {
            respond(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$_GET['id']]);

        if ($stmt->rowCount() === 0) {
            respond(404, ['error' => 'not found']);
        }

        respond(200, ['deleted' => true]);
    }

    header('Allow: GET, POST, PUT, DELETE');
    respond(405, ['error' => 'method not allowed']);

} catch (Throwable $e) {
    respond(500, ['error' => 'server error']);
}
