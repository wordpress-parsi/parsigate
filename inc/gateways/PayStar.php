<?php

namespace ParsiGate\gateways;

if (!defined('ABSPATH')) exit;

class PayStar extends Base
{

    public function pay(array $args = []): array
    {
        // Setup Sign
        $sign = hash_hmac('sha512', "{$args['amount']}#{$args['order_id']}#{$args['callback']}", $args['sign_key']);

        // Setup Body
        $body = [
            'amount' => $args['amount'],
            'order_id' => $args['order_id'],
            'callback' => $args['callback'],
            'sign' => $sign,
            'name' => ($args['name'] ?? ''),
            'phone' => ($args['mobile'] ?? '')
        ];

        // Setup Headers
        $headers = [
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'Authorization' => 'Bearer ' . $args['gateway_id'],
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

        $url = 'https://core.paystar.ir/api/pardakht/create';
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
        if (isset($json['data']['token']) and !empty($json['data']['token'])) {

            return $this->success(
                [
                    'authority' => $json['data']['ref_num'],
                    'redirect' => [
                        'with_post' => true,
                        'url' => 'https://core.paystar.ir/api/pardakht/payment',
                        'inputs' => [
                            'token' => $json['data']['token']
                        ]
                    ]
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
        if ($args['status'] == '-98') {
            return $this->error();
        }

        // Check Require
        if (empty($args['card_number']) || empty($args['tracking_code'])) {
            return $this->error();
        }

        // Sign
        $sign = hash_hmac('sha512', "{$args['amount']}#{$args['ref_num']}#{$args['card_number']}#{$args['tracking_code']}", $args['sign_key']);

        // Setup Body
        $body = [
            'amount' => $args['amount'],
            'ref_num' => $args['ref_num'],
            'sign' => $sign,
        ];

        // Setup Headers
        $headers = [
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'Authorization' => 'Bearer ' . $args['gateway_id'],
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

        $url = 'https://core.paystar.ir/api/pardakht/verify';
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

        if (isset($json['data']['ref_num']) and !empty($json['data']['ref_num'])) {

            return $this->success(
                [
                    'transaction_id' => $json['data']['ref_num']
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