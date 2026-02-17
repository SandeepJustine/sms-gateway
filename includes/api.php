<?php

require '/config/config.php';
require '/config/helpers.php';
require '/api/OneKhusaClient.php';

$config = require '/config/config.php';
$client = new OneKhusaClient($config);

$path = $_GET['action'] ?? '';

try {

    switch ($path) {

        case 'request-to-pay':
            jsonResponse(
                $client->requestToPay(
                    amount: (float) $_POST['amount'],
                    description: $_POST['description'],
                    reference: $_POST['reference'],
                    capturedBy: $_POST['capturedBy']
                )
            );

        case 'get-transaction':
            jsonResponse(
                $client->getTransaction($_GET['reference'])
            );

        case 'get-transactions':
            jsonResponse(
                $client->getTransactions([
                    'transactionDate' => $_GET['date'],
                    'pageNumber' => $_GET['page'] ?? 1,
                    'numberOfReturnedRows' => $_GET['limit'] ?? 20,
                    'isIncremental' => true,
                    'searchBy' => $_GET['searchBy'] ?? null,
                    'searchText' => $_GET['searchText'] ?? null
                ])
            );

        case 'get-connectors':
            jsonResponse(
                $client->getAllConnectors()
            );


        default:
            jsonResponse(['error' => 'Invalid endpoint'], 404);
    }

} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
