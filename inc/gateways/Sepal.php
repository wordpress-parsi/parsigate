<?php

namespace ParsiGate\gateways;

if (!defined('ABSPATH')) exit;

class Sepal extends Base
{

    public function pay(array $args = []): array
    {

        // SandBox
        $isSandbox = (isset($args['sandbox']) and $args['sandbox'] === true);

        // Setup Body
        $body = [
            'apiKey' => ($isSandbox === true ? 'test' : $args['apiKey']),
            'amount' => $args['amount'],
            'callbackUrl' => $args['callbackUrl'],
            'invoiceNumber' => $args['invoiceNumber'],
            'callbackMethod' => 'post',
            'description' => $args['description'],
        ];

        // Additional
        foreach (['payerName', 'payerMobile', 'payerEmail'] as $add_key) {
            if (!empty($args[$add_key])) {
                $body[$add_key] = $args[$add_key];
            }
        }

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

        $sandboxPrefix = ($isSandbox === true ? 'sandbox/' : '');
        $url = 'https://payment.sepal.ir/api/v1/' . $sandboxPrefix . 'payment/request/';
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
        if (isset($json['status']) and $json['status'] === true and !empty($json['paymentNumber'])) {

            return $this->success(
                [
                    'authority' => $json['paymentNumber'],
                    'redirect' => sprintf('https://payment.sepal.ir/api/v1/' . $sandboxPrefix . 'payment/%s/', $json['paymentNumber'])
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

        // SandBox
        $isSandbox = (isset($args['sandbox']) and $args['sandbox'] === true);

        // Check Status
        if ($args['status'] != '1') {
            return $this->error();
        }

        // Check Require
        if (empty($args['paymentNumber']) || empty($args['invoiceNumber']) || empty($args['referenceNumber'])) {
            return $this->error();
        }

        // Setup Body
        $body = [
            "apiKey" => ($isSandbox === true ? 'test' : $args['apiKey']),
            "paymentNumber" => $args['paymentNumber'],
            "invoiceNumber" => $args['invoiceNumber']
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

        $sandboxPrefix = ($isSandbox === true ? 'sandbox/' : '');
        $url = 'https://payment.sepal.ir/api/v1/' . $sandboxPrefix . 'payment/verify/';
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

        if (isset($json['status']) and $json['status'] === true and !empty($json['referenceNumber'])) {

            return $this->success(
                [
                    'transaction_id' => $json['referenceNumber']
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