<?php

namespace ParsiGate\gateways;

if (!defined('ABSPATH')) exit;

class NovinoPay extends Base
{

    public function pay(array $args = []): array
    {

        // Setup Body
        $body = [
            'merchant_id' => $args['merchant_id'],
            'amount' => $args['amount'],
            'callback_url' => $args['callback_url'],
            'callback_method' => 'GET',
            'invoice_id' => (string)$args['invoice_id'],
            'description' => $args['description'],
            "plugin" => "ParsiGate",
            "name" => ($args['name'] ?? ''),
            "email" => ($args['email'] ?? ''),
            "mobile" => ($args['mobile'] ?? '')
        ];

        // Setup Headers
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        ];

        // Setup Request args
        $request = [
            'body' => wp_json_encode($body),
            'timeout' => 30,
            'redirection' => '5',
            'httpsversion' => '1.0',
            'blocking' => true,
            'headers' => $headers,
            'cookies' => array()
        ];

        $url = 'https://api.novinopay.com/payment/ipg/v2/request';
        $response = wp_remote_post($url, $request);
        $status_code = wp_remote_retrieve_response_code($response);
        if (is_wp_error($response)) {

            return $this->error(
                $response->get_error_message(),
                [
                    'url' => $url,
                    'body' => $body,
                    'response' => (array)$response->get_error_message(),
                    'header' => $headers,
                ],
                $status_code
            );
        }

        // Get Response Body
        $response_body = wp_remote_retrieve_body($response);
        $json = json_decode($response_body, true);

        // Success
        if (isset($json['status']) and $json['status'] == "100" and isset($json['data']['payment_url'])) {

            return $this->success(
                [
                    'authority' => $json['data']['authority'],
                    'redirect' => $json['data']['payment_url']
                ],
                [
                    'url' => $url,
                    'body' => $body,
                    'response' => $json,
                    'header' => $headers,
                ],
                $status_code
            );
        }

        // Setup Errors
        $error_messages = !empty($json['message']) ? $json['message'] : $json;

        // Error
        return $this->error(
            $error_messages,
            [
                'url' => $url,
                'body' => $body,
                'response' => $json,
                'header' => $headers,
            ],
            $status_code
        );
    }

    public function verify(array $args = []): array
    {

        // Check Status
        if ($args['PaymentStatus'] != 'OK') {
            return $this->error();
        }

        // Check Require
        if (empty($args['Authority']) || empty($args['InvoiceID'])) {
            return $this->error();
        }

        // Setup Body
        $body = [
            'merchant_id' => $args['merchant_id'],
            'authority' => $args['Authority'],
            'amount' => $args['amount'],
        ];

        // Setup Headers
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        ];

        // Setup Request args
        $request = [
            'body' => wp_json_encode($body),
            'timeout' => 30,
            'redirection' => '5',
            'httpsversion' => '1.0',
            'blocking' => true,
            'headers' => $headers,
            'cookies' => array()
        ];

        $url = 'https://api.novinopay.com/payment/ipg/v2/verification';
        $response = wp_remote_post($url, $request);
        $status_code = wp_remote_retrieve_response_code($response);
        if (is_wp_error($response)) {

            return $this->error(
                $response->get_error_message(),
                [
                    'url' => $url,
                    'body' => $body,
                    'response' => (array)$response->get_error_message(),
                    'header' => $headers,
                ],
                $status_code
            );
        }

        // Get Response Body
        $response_body = wp_remote_retrieve_body($response);
        $json = json_decode($response_body, true);

        if (isset($json['status']) and in_array($json['status'], [100, 101])) {

            return $this->success(
                [
                    'transaction_id' => ($json['data']['trans_id'] ?? $args['Authority'])
                ],
                [
                    'url' => $url,
                    'body' => $body,
                    'response' => $json,
                    'header' => $headers,
                ],
                $status_code
            );
        }

        // Setup Errors
        $error_messages = !empty($json['message']) ? $json['message'] : $json;

        // Error
        return $this->error(
            $error_messages,
            [
                'url' => $url,
                'body' => $body,
                'response' => $json,
                'header' => $headers,
            ],
            $status_code
        );
    }
}