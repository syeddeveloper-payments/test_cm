<?php
class PayByUAT {
    private $merchantPrivateKey;
    private $paybyPublicKey;
    private $baseUrl = 'https://api.payby.com/sgs/api/acquire2/placeOrder';
    private $partnerId = '200017040955'; // Replace with your actual Partner ID

    public function __construct() {
        // Load the keys
        $this->merchantPrivateKey = openssl_pkey_get_private(
            file_get_contents('Merchant_private_key.pem')
        );

     


        $this->paybyPublicKey = openssl_pkey_get_public(
            file_get_contents('PayBy_key_public_key.pem')
        );
        
        if (!$this->merchantPrivateKey) {
            throw new Exception("Failed to load merchant private key");
        }
        
        if (!$this->paybyPublicKey) {
            throw new Exception("Failed to load PayBy public key");
        }
    }

    /**
     * Create an order and get payment URL
     */
    public function createOrder(array $bizContent, $contentLanguage = 'en') {
        $requestData = [
            'requestTime' => round(microtime(true) * 1000),
            'bizContent' => $bizContent
        ];
        
        $jsonRequest = json_encode($requestData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('JSON encode error: ' . json_last_error_msg());
        }
        
        $signature = $this->generateSignature($jsonRequest);
        
        $headers = [
            'Content-Language: ' . $contentLanguage,
            'Content-Type: application/json',
            'sign: ' . $signature,
            'Partner-Id: ' . $this->partnerId
        ];
        
        return $this->callApi($jsonRequest, $headers);
    }
    
    private function generateSignature($data) {
        if (!openssl_sign($data, $signature, $this->merchantPrivateKey, OPENSSL_ALGO_SHA256)) {
            throw new Exception('Signature generation failed: ' . openssl_error_string());
        }
        return base64_encode($signature);
    }
    
    private function callApi($jsonData, $headers) {
        $ch = curl_init($this->baseUrl);
        
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonData,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => 30
        ]);
        
        $response = curl_exec($ch);
        
        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new Exception('Curl error: ' . $error);
        }
        
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        
        $responseHeaders = substr($response, 0, $headerSize);
        $responseBody = substr($response, $headerSize);
        
        if ($httpCode !== 200) {
            $errorData = json_decode($responseBody, true) ?? [];
            throw new Exception(sprintf(
                'API error (HTTP %d): %s',
                $httpCode,
                $errorData['message'] ?? $errorData['error'] ?? 'Unknown error'
            ));
        }
        
        $responseData = json_decode($responseBody, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON response: ' . json_last_error_msg());
        }
        
        return $responseData;
    }
}

// 1. Initialize PayBy UAT
try {
    $payby = new PayByUAT();
    
    $orderData = [
        'merchantOrderNo' => 'ORDER_' . time(),
        'subject' => 'Test Product Purchase',
        'totalAmount' => [
            'currency' => 'AED',
            'amount' => 100.00
        ],
        // 'paySceneCode' => 'PAYPAGE',
        'paySceneCode' => 'EWALLET',
        'paySceneParams' => [
            'redirectUrl' => 'https://mrdost.com/payment/return',
            'eWalletCode' => 'botim-pay',
            'oneTimePayment' => True
        ],
        'notifyUrl' => 'https://mrdost.com/payment/notify',
        'reserved' => 'Test order'
    ];
    
    $response = $payby->createOrder($orderData);
    
    // Correct way to access tokenUrl in the actual response structure:
    if (!empty($response['body']['interActionParams']['tokenUrl'])) {
        $paymentUrl = $response['body']['interActionParams']['tokenUrl'];
        
        if (filter_var($paymentUrl, FILTER_VALIDATE_URL)) {
            header("Location: " . $paymentUrl);
            exit;
        } else {
            throw new Exception('Invalid payment URL format');
        }
    } else {
        // Debug output to help identify issues
        echo "<pre>Full Response:\n";
        print_r($response);
        echo "</pre>";
        throw new Exception('Token URL not found in body->interActionParams');
    }
    
} catch (Exception $e) {
    echo "<h2>Error</h2>";
    echo "<p>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    error_log("PayBy Error: " . $e->getMessage());
    
    // Show full error details if available
    if (isset($response)) {
        echo "<h3>Full Response:</h3>";
        echo "<pre>" . print_r($response, true) . "</pre>";
    }
}
?>