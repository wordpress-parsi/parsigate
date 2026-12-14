<?php

namespace ParsiGate;

use ParsiGate\gateways\AqayePardakht;
use ParsiGate\gateways\AsanPardakht;
use ParsiGate\gateways\Azkivam;
use ParsiGate\gateways\CardToCard;
use ParsiGate\gateways\DigiPay;
use ParsiGate\gateways\IranKish;
use ParsiGate\gateways\IranDargah;
use ParsiGate\gateways\Jibit;
use ParsiGate\gateways\Mellat;
use ParsiGate\gateways\Melli;
use ParsiGate\gateways\NovinoPay;
use ParsiGate\gateways\Parsian;
use ParsiGate\gateways\ParsPal;
use ParsiGate\gateways\PayStar;
use ParsiGate\gateways\Sepal;
use ParsiGate\gateways\Vandar;
use ParsiGate\gateways\Pasargad;
use ParsiGate\gateways\PayPing;
use ParsiGate\gateways\Saderat;
use ParsiGate\gateways\Sep;
use ParsiGate\gateways\Shepa;
use ParsiGate\gateways\SnappPay;
use ParsiGate\gateways\Tara;
use ParsiGate\gateways\Test;
use ParsiGate\Gateways\ZarinPal;
use ParsiGate\gateways\ZarinPlus;
use ParsiGate\gateways\Zibal;
use WPParsidate\Addons\ParsiGateOption\ParsiGateOption;

if (!defined('ABSPATH')) exit;

class Gateways
{
    public function __construct()
    {
    }

    public static function types()
    {
        $list = [
            'bank' => __('Bank Gateway', 'parsigate'),
            'intermediary' => __('Intermediary Gateway', 'parsigate'),
            'installment' => __('Installment Gateway', 'parsigate'),
            'offline' => __('Offline Gateway', 'parsigate')
        ];

        return apply_filters('parsigate_gateways_types', $list);
    }

    public static function list()
    {
        $list = [

            // Bank Gateway
            'parsian' => [
                'title' => __('Parsian', 'parsigate'),
                'class' => Parsian::class,
                'website' => 'pec.ir',
                'type' => 'bank',
                'usage' => ['woocommerce'],
                'requirement' => (Utility::is_soap_enabled() === false ? __("Note: To activate the Gateway, the SoapClient module must be enabled in your host's PHP settings.", "parsigate") : ''),
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'merchant_id' => [
                            'title' => __('Merchant ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway merchant id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            'LoginAccount' => $option['merchant_id'],
                            'Amount' => $amount,
                            'OrderId' => $order->get_id() . wp_rand(1, 10000),
                            'CallBackUrl' => $callback_url,
                            'AdditionalData' => WooCommerce::get_order_description($order, 'parsian')
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $token = (isset($request['post']['Token']) ? sanitize_text_field($request['post']['Token']) : '');

                        // The token must be one that was issued for this order, otherwise the
                        // receipt of another (cheaper) order could be confirmed for this one.
                        if (!Gateways::is_issued_for_order($order, $token, '_wpp_parsian_tokens')) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'LoginAccount' => $option['merchant_id'],
                            'Token' => $token
                        ];
                    }
                ]
            ],
            'pasargad' => [
                'title' => __('Pasargad', 'parsigate'),
                'class' => Pasargad::class,
                'website' => 'pep.co.ir',
                'type' => 'bank',
                'usage' => ['woocommerce'],
                'auth' => function ($option, $class, $args) {

                    $tokens = new Tokens('pasargad');
                    if (!$tokens->is_valid()) {

                        $token = $class->call('token', [
                            'username' => $option['username'],
                            'password' => $option['password']
                        ]);
                        if ($token['success'] === false) {
                            return new \WP_Error('invalid_token', $token['message']);
                        }

                        $access_token = $token['data']['access_token'];
                        $tokens->store($access_token, MINUTE_IN_SECONDS * 10);
                    } else {
                        $access_token = $tokens->get_value();
                    }

                    return $access_token;
                },
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'terminal_id' => [
                            'title' => __('Terminal No.', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __("Please enter the gateway terminal number.", "parsigate"),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'username' => [
                            'title' => __('Username', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'password' => [
                            'title' => __('Password', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway password.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $tokens = new Tokens('pasargad');

                        $iranTime = new \DateTime('now', new \DateTimeZone('Asia/Tehran'));
                        $invoiceDate = $iranTime->format("Y/m/d H:i:s");

                        return [
                            "access_token" => $tokens->get_value(),
                            "amount" => $amount,
                            "invoice" => time() . $order->get_id(),
                            "invoiceDate" => $invoiceDate,
                            "serviceCode" => 8,
                            "serviceType" => 'PURCHASE',
                            "callbackApi" => $callback_url,
                            "payerMail" => '',
                            "mobileNumber" => $order->get_billing_phone(),
                            "terminalNumber" => $option['terminal_id']
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $invoiceId = (isset($request['get']['invoiceId']) ? sanitize_text_field($request['get']['invoiceId']) : '');
                        $status = (isset($request['get']['status']) ? sanitize_text_field($request['get']['status']) : '');
                        $referenceNumber = (isset($request['get']['referenceNumber']) ? sanitize_text_field($request['get']['referenceNumber']) : '');
                        $trackId = (isset($request['get']['trackId']) ? sanitize_text_field($request['get']['trackId']) : '');

                        // ParsiGate creates the invoice as time() followed by the order ID, so an
                        // invoice of another order must not be inquired and confirmed for this one.
                        if ($invoiceId !== '' && !preg_match('/^\d{10}' . preg_quote((string)$order->get_id(), '/') . '$/', $invoiceId)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        $tokens = new Tokens('pasargad');

                        return [
                            'access_token' => $tokens->get_value(),
                            'invoiceId' => $invoiceId,
                            'status' => $status,
                            'referenceNumber' => $referenceNumber,
                            'trackId' => $trackId
                        ];
                    }
                ]
            ],
            'saman' => [
                'title' => __('Saman (Sep)', 'parsigate'),
                'class' => Sep::class,
                'website' => 'sep.ir',
                'type' => 'bank',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'terminal_id' => [
                            'title' => __('Terminal No.', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __("Please enter the gateway terminal number.", "parsigate"),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $name = $order->get_billing_company();
                        if (!empty($order->get_billing_first_name()) || !empty($order->get_billing_last_name())) {
                            $name = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
                        }

                        return [
                            "action" => "token",
                            "TerminalId" => $option['terminal_id'],
                            "Amount" => $amount,
                            "ResNum" => $order->get_id(),
                            "RedirectUrl" => $callback_url,
                            "CellNumber" => $order->get_billing_phone(),
                            "ResNum1" => mb_substr($name, 0, 50),
                            "ResNum2" => mb_substr($order->get_billing_email(), 0, 50),
                            "ResNum3" => (is_user_logged_in() ? mb_substr(wp_get_current_user()->user_login, 0, 50) : ''),
                            "ResNum4" => ''
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $State = (isset($request['post']['State']) ? sanitize_text_field($request['post']['State']) : '');
                        $ResNum = (isset($request['post']['ResNum']) ? sanitize_text_field($request['post']['ResNum']) : '');
                        $RefNum = (isset($request['post']['RefNum']) ? sanitize_text_field($request['post']['RefNum']) : '');

                        return [
                            'State' => $State,
                            'ResNum' => $ResNum,
                            'RefNum' => $RefNum,
                            'TerminalNumber' => $option['terminal_id'],
                            'Amount' => $amount,
                        ];
                    }
                ]
            ],
            'mellat' => [
                'title' => __('Mellat (BehPardakht)', 'parsigate'),
                'class' => Mellat::class,
                'website' => 'behpardakht.com',
                'type' => 'bank',
                'usage' => ['woocommerce'],
                'requirement' => (Utility::is_soap_enabled() === false ? __("Note: To activate the Gateway, the SoapClient module must be enabled in your host's PHP settings.", "parsigate") : ''),
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'terminal' => [
                            'title' => __('Terminal No.', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __("Please enter the gateway terminal number.", "parsigate"),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'username' => [
                            'title' => __('Username', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'password' => [
                            'title' => __('Password', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            'terminalId' => $option['terminal'],
                            'userName' => $option['username'],
                            'userPassword' => $option['password'],
                            'orderId' => $order->get_id(),
                            'amount' => $amount,
                            'localDate' => gmdate('Ymd'),
                            'localTime' => gmdate('His'),
                            'additionalData' => WooCommerce::get_order_description($order, 'mellat'),
                            'callBackUrl' => $callback_url,
                            'payerId' => $order->get_customer_id()
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $resCode = (isset($request['post']['ResCode']) ? sanitize_text_field($request['post']['ResCode']) : '');
                        $saleOrderId = (isset($request['post']['SaleOrderId']) ? sanitize_text_field($request['post']['SaleOrderId']) : '');
                        $saleReferenceId = (isset($request['post']['SaleReferenceId']) ? sanitize_text_field($request['post']['SaleReferenceId']) : '');
                        $CardHolderInfo = (isset($request['post']['CardHolderInfo']) ? sanitize_text_field($request['post']['CardHolderInfo']) : '');
                        $CardHolderPan = (isset($request['post']['CardHolderPan']) ? sanitize_text_field($request['post']['CardHolderPan']) : '');
                        $FinalAmount = (isset($request['post']['FinalAmount']) ? sanitize_text_field($request['post']['FinalAmount']) : '');

                        // ParsiGate sends the order ID as orderId, so the bank returns it as
                        // SaleOrderId. Payments started by Parsi Date stored theirs in order meta.
                        // Anything else is the receipt of another order and must not be verified.
                        $issued_sale_order_ids = [(string)$order->get_id()];
                        $legacy_sale_order_id = $order->get_meta('_wpp_mellat_sale_order_id', true);
                        if (is_scalar($legacy_sale_order_id) && (string)$legacy_sale_order_id !== '') {
                            $issued_sale_order_ids[] = (string)$legacy_sale_order_id;
                        }

                        if ($resCode == '0' && ($saleOrderId === '' || !in_array($saleOrderId, $issued_sale_order_ids, true))) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'ResCode' => $resCode,
                            'terminalId' => $option['terminal'],
                            'userName' => $option['username'],
                            'userPassword' => $option['password'],
                            'orderId' => $saleOrderId,
                            'saleOrderId' => $saleOrderId,
                            'saleReferenceId' => $saleReferenceId,
                            'CardHolderInfo' => $CardHolderInfo,
                            'CardHolderPan' => $CardHolderPan,
                            'FinalAmount' => $FinalAmount
                        ];
                    }
                ]
            ],
            'melli' => [
                'title' => __('Melli (Sadad)', 'parsigate'),
                'class' => Melli::class,
                'website' => 'sadadpsp.ir',
                'type' => 'bank',
                'usage' => ['woocommerce'],
                'requirement' => (Utility::is_enable_open_ssl() === false ? __("Note: To activate the Gateway, the OpenSSL module must be enabled in your host's PHP settings.", "parsigate") : ''),
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'terminal_id' => [
                            'title' => __('Terminal No.', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __("Please enter the gateway terminal number.", "parsigate"),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'merchant_id' => [
                            'title' => __('Merchant ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway merchant id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'key' => [
                            'title' => __('Gateway Key', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            'TerminalId' => $option['terminal_id'],
                            'MerchantId' => $option['merchant_id'],
                            'Key' => $option['key'],
                            'Amount' => $amount,
                            'ReturnUrl' => $callback_url,
                            'LocalDateTime' => gmdate("m/d/Y g:i:s a"),
                            'OrderId' => $order->get_id()
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $OrderId = (isset($request["post"]["OrderId"]) ? sanitize_text_field($request["post"]["OrderId"]) : '');
                        $Token = (isset($request["post"]["token"]) ? sanitize_text_field($request["post"]["token"]) : '');
                        $ResCode = (isset($request["post"]["ResCode"]) ? sanitize_text_field($request["post"]["ResCode"]) : '');

                        // The token must be one that was issued for this order, otherwise the
                        // receipt of another (cheaper) order could be verified for this one.
                        if ($ResCode == '0' && !Gateways::is_issued_for_order($order, $Token, '_wpp_melli_tokens')) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'ResCode' => $ResCode,
                            'Token' => $Token,
                            'Key' => $option['key'],
                        ];
                    }
                ]
            ],
            'asanpardakht' => [
                'title' => __('Asan Pardakht', 'parsigate'),
                'class' => AsanPardakht::class,
                'website' => 'asanpardakht.ir',
                'type' => 'bank',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'merchant_id' => [
                            'title' => __('Merchant ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway merchant id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'username' => [
                            'title' => __('Username', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway username.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'password' => [
                            'title' => __('Password', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway password.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'before' => function ($amount, $order, $option, $class) {

                        $order->update_meta_data('localInvoiceId', time() . $order->get_id());
                        $order->save();
                    },
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            'username' => $option['username'],
                            'password' => $option['password'],
                            'serviceTypeId' => 1,
                            'merchantConfigurationId' => (int)$option['merchant_id'],
                            'localInvoiceId' => (int)$order->get_meta('localInvoiceId', true, ''),
                            'amountInRials' => (int)$amount,
                            'localDate' => (new \DateTime('Asia/Tehran'))->format('Ymd His'),
                            'callbackURL' => $callback_url,
                            'paymentId' => '0',
                            'additionalData' => '',
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        return [
                            'username' => $option['username'],
                            'password' => $option['password'],
                            'merchantConfigurationId' => $option['merchant_id'],
                            'localInvoiceId' => $order->get_meta('localInvoiceId', true, ''),
                        ];
                    }
                ]
            ],
            'saderat' => [
                'title' => __('Saderat (Sepehr)', 'parsigate'),
                'class' => Saderat::class,
                'website' => 'sepehrpay.com',
                'type' => 'bank',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'terminal_id' => [
                            'title' => __('Terminal No.', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'desc_tip' => false,
                            'description' => __("Please enter the gateway terminal number.", "parsigate"),
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            'Amount' => $amount,
                            'callbackURL' => $callback_url,
                            'InvoiceID' => $order->get_id(),
                            'TerminalID' => $option['terminal_id'],
                            'Payload' => $order->get_billing_phone()
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $invoiceNumber = (isset($request['post']['invoiceid'])) ? sanitize_text_field($request['post']['invoiceid']) : "";
                        $digitalreceipt = (isset($request['post']['digitalreceipt'])) ? sanitize_text_field($request['post']['digitalreceipt']) : "";
                        $respcode = (isset($request['post']['respcode'])) ? sanitize_text_field($request['post']['respcode']) : "";
                        $rrn = (isset($request['post']['rrn'])) ? sanitize_text_field($request['post']['rrn']) : "";

                        return [
                            'respcode' => $respcode,
                            'digitalreceipt' => $digitalreceipt,
                            'Tid' => $option['terminal_id'],
                            'amount' => $amount,
                            'rrn' => $rrn,
                            'invoiceNumber' => $invoiceNumber
                        ];
                    }
                ]
            ],
            'irankish' => [
                'title' => __('Iran Kish', 'parsigate'),
                'class' => IranKish::class,
                'website' => 'irankish.com',
                'type' => 'bank',
                'usage' => ['woocommerce'],
                'requirement' => (Utility::is_enable_open_ssl() === false ? __("Note: To activate the Gateway, the OpenSSL module must be enabled in your host's PHP settings.", "parsigate") : ''),
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'terminal_id' => [
                            'title' => __('Terminal No.', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __("Please enter the gateway terminal number.", "parsigate"),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'password' => [
                            'title' => __('Password', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway password.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'acceptorId' => [
                            'title' => __('Acceptor Id', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway acceptor Id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'pub_key' => [
                            'title' => __('Public Key', 'parsigate'),
                            'type' => 'textarea',
                            'css' => 'direction: ltr; text-align: left; min-height: 150px;',
                            'default' => '',
                            'description' => __('Enter the complete IranKish public key, including BEGIN PUBLIC KEY and END PUBLIC KEY. The raw Base64 key is also accepted.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            "pub_key" => ($option['pub_key'] ?? ''),
                            "password" => ($option['password'] ?? ''),
                            "acceptorId" => ($option['acceptorId'] ?? ''),
                            "amount" => $amount,
                            "billInfo" => null,
                            "requestId" => uniqid(),
                            "paymentId" => (string)$order->get_id(),
                            "requestTimestamp" => time(),
                            "revertUri" => $callback_url,
                            "terminalId" => ($option['terminal_id'] ?? ''),
                            "transactionType" => "Purchase"
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $responseCode = (isset($request['post']['responseCode']) ? sanitize_text_field($request['post']['responseCode']) : '');
                        $retrievalReferenceNumber = (isset($request['post']['retrievalReferenceNumber']) ? sanitize_text_field($request['post']['retrievalReferenceNumber']) : '');
                        $systemTraceAuditNumber = (isset($request['post']['systemTraceAuditNumber']) ? sanitize_text_field($request['post']['systemTraceAuditNumber']) : '');
                        $tokenIdentity = (isset($request['post']['token']) ? sanitize_text_field($request['post']['token']) : '');

                        // Must be the payment started for this order (see is_issued_for_order)
                        if (($responseCode === '0' || $responseCode === '00' || $tokenIdentity !== '')
                            && !Gateways::is_issued_for_order($order, $tokenIdentity)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'terminalId' => ($option['terminal_id'] ?? ''),
                            'responseCode' => $responseCode,
                            'retrievalReferenceNumber' => $retrievalReferenceNumber,
                            'systemTraceAuditNumber' => $systemTraceAuditNumber,
                            'tokenIdentity' => $tokenIdentity
                        ];
                    }
                ]
            ],

            // Intermediary Gateway
            'zarinpal' => [
                'title' => __('ZarinPal', 'parsigate'),
                'class' => Zarinpal::class,
                'website' => 'zarinpal.com',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => true,
                    'settings' => [
                        'merchant_id' => [
                            'title' => __('Merchant ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway merchant id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $metadata = [];
                        if (!empty($order->get_billing_phone())) {
                            $metadata['mobile'] = $order->get_billing_phone();
                        }

                        return [
                            "sandbox" => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            "merchant_id" => $option['merchant_id'],
                            "amount" => $amount,
                            "callback_url" => $callback_url,
                            "description" => WooCommerce::get_order_description($order, 'zarinpal'),
                            "metadata" => $metadata,
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $authority = (isset($request['get']['Authority']) ? sanitize_text_field($request['get']['Authority']) : '');
                        $status = (isset($request['get']['Status']) ? sanitize_text_field($request['get']['Status']) : '');

                        // Must be the payment started for this order (see is_issued_for_order)
                        if ($authority !== '' && !Gateways::is_issued_for_order($order, $authority)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'sandbox' => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            "merchant_id" => $option['merchant_id'],
                            "amount" => $amount,
                            'Authority' => $authority,
                            'Status' => $status
                        ];
                    }
                ]
            ],
            'zibal' => [
                'title' => __('Zibal', 'parsigate'),
                'class' => Zibal::class,
                'website' => 'zibal.ir',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => true,
                    'settings' => [
                        'merchant_id' => [
                            'title' => __('Merchant ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway merchant id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            "sandbox" => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            'merchant' => $option['merchant_id'],
                            'amount' => $amount,
                            'callbackUrl' => $callback_url,
                            'orderId' => $order->get_id(),
                            'mobile' => trim($order->get_billing_phone()),
                            'email' => $order->get_billing_email(),
                            'description' => WooCommerce::get_order_description($order, 'zibal')
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $success = (isset($request['get']['success']) ? sanitize_text_field($request['get']['success']) : '');

                        // Zibal trackId is always numeric. Keep digits only so nothing else
                        // from the callback URL is sent to the bank or stored in the log.
                        $trackId = ((isset($request['get']['trackId']) && is_scalar($request['get']['trackId'])) ? preg_replace('/\D/', '', (string)$request['get']['trackId']) : '');

                        // Zibal verify does not check the amount and also accepts an already
                        // verified trackId (result 201), so the trackId must be the one issued
                        // for this order. Otherwise a paid cheap order could settle this one.
                        if ($success == '1' && !Gateways::is_issued_for_order($order, $trackId)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'sandbox' => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            "merchant" => $option['merchant_id'],
                            'trackId' => $trackId,
                            'success' => $success,
                        ];
                    }
                ]
            ],
            'payping' => [
                'title' => __('PayPing', 'parsigate'),
                'class' => PayPing::class,
                'website' => 'payping.io',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'settings' => [
                        'token' => [
                            'title' => __('Token', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $payerName = $order->get_billing_company();
                        if (!empty($order->get_billing_first_name()) || !empty($order->get_billing_last_name())) {
                            $payerName = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
                        }

                        $email = $order->get_billing_email();
                        $mobile = eng_number($order->get_billing_phone());

                        $payerIdentity = '';
                        if (is_email($email)) {
                            $payerIdentity = $email;
                        } elseif (!empty($mobile)) {
                            $payerIdentity = $mobile;
                        }

                        return [
                            'token' => $option['token'],
                            'payerName' => $payerName,
                            'Amount' => $amount,
                            'payerIdentity' => $payerIdentity,
                            'returnUrl' => $callback_url,
                            'Description' => WooCommerce::get_order_description($order, 'payping'),
                            'clientRefId' => (string)$order->get_id()
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        if (!isset($request['post']['status']) || !isset($request['post']['data'])) {
                            return ['success' => false];
                        }

                        if ($request['post']['status'] != '1') {
                            return ['success' => false];
                        }

                        $raw = sanitize_text_field($request['post']['data']);

                        $sanitize = str_ireplace("\\", "", $raw);
                        $data = json_decode($sanitize, true);
                        if (!is_array($data) || empty($data) || !isset($data['paymentRefId']) || !isset($data['paymentCode'])) {
                            return ['success' => false];
                        }

                        $paymentCode = trim((string)$data['paymentCode']);

                        // Must be the payment started for this order (see is_issued_for_order)
                        if ($paymentCode !== '' && !Gateways::is_issued_for_order($order, $paymentCode)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'token' => $option['token'],
                            'PaymentRefId' => trim((string)$data['paymentRefId']),
                            "paymentCode" => trim((string)$data['paymentCode']),
                            "amount" => $amount
                        ];
                    }
                ]
            ],
            'vandar' => [
                'title' => __('Vandar', 'parsigate'),
                'class' => Vandar::class,
                'website' => 'vandar.io',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'api_key' => [
                            'title' => __('API Key', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Enter the Vandar IPG API key.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {
                        $mobile = $order->get_billing_phone();

                        if (function_exists('eng_number')) {
                            $mobile = eng_number($mobile);
                        }

                        return [
                            'api_key' => $option['api_key'] ?? '',
                            'amount' => $amount,
                            'callback_url' => $callback_url,
                            'mobile_number' => $mobile,
                            'factorNumber' => (string)$order->get_id(),
                            'description' => WooCommerce::get_order_description($order, 'vandar'),
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {
                        $token = isset($request['get']['token'])
                            ? sanitize_text_field($request['get']['token'])
                            : '';

                        $payment_status = isset($request['get']['payment_status'])
                            ? sanitize_text_field($request['get']['payment_status'])
                            : '';

                        $authority = (string)$order->get_meta('authority', true);

                        if (
                            empty($token) ||
                            empty($authority) ||
                            !hash_equals($authority, $token)
                        ) {
                            return new \WP_Error(
                                'invalid_vandar_callback',
                                __('Invalid Vandar callback token.', 'parsigate')
                            );
                        }

                        return [
                            'api_key' => $option['api_key'] ?? '',
                            'token' => $token,
                            'payment_status' => $payment_status,
                            'amount' => $amount,
                            'order_id' => (string)$order->get_id(),
                        ];
                    }
                ]
            ],
            'parspal' => [
                'title' => __('ParsPal', 'parsigate'),
                'class' => ParsPal::class,
                'website' => 'parspal.com',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => true,
                    'settings' => [
                        'merchant_id' => [
                            'title' => __('API Key', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway API Key', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $name = $order->get_billing_company();
                        if (!empty($order->get_billing_first_name()) || !empty($order->get_billing_last_name())) {
                            $name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
                        }

                        return [
                            'sandbox' => isset($option['sandbox']) && $option['sandbox'] === 'yes',
                            'merchant_id' => $option['merchant_id'] ?? '',
                            'amount' => $amount,
                            'return_url' => $callback_url,
                            'order_id' => (string)$order->get_id(),
                            'description' => WooCommerce::get_order_description($order, 'parspal'),
                            'name' => $name,
                            'mobile' => eng_number($order->get_billing_phone()),
                            'email' => $order->get_billing_email(),
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $status = isset($request['get']['status']) ? sanitize_text_field($request['get']['status']) : '';
                        $receipt_number = isset($request['get']['receipt_number']) ? sanitize_text_field($request['get']['receipt_number']) : '';

                        return [
                            'sandbox' => isset($option['sandbox']) && $option['sandbox'] === 'yes',
                            'merchant_id' => $option['merchant_id'] ?? '',
                            'amount' => $amount,
                            'status' => $status,
                            'receipt_number' => $receipt_number,
                        ];
                    }
                ]
            ],
            'irandargah'    => [
                'title'       => __( 'IranDargah', 'parsigate' ),
                'description' => __( 'Secure online payment through IranDargah.', 'parsigate' ),
                'class'       => IranDargah::class,
                'website'     => 'irandargah.com',
                'type'        => 'intermediary',
                'usage'       => [ 'woocommerce' ],
                'woocommerce' => [
                    'sandbox'  => true,
                    'settings' => [
                        'irandargah_links'   => [
                            'title'       => __( 'IranDargah links', 'parsigate' ),
                            'type'        => 'title',
                            'description' => '<a href="https://panel.irandargah.com/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'IranDargah panel', 'parsigate' ) . '</a> | <a href="https://panel.irandargah.com/register" target="_blank" rel="noopener noreferrer">' . esc_html__( 'IranDargah registration', 'parsigate' ) . '</a> | <a href="https://docs.irandargah.com/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'IranDargah documentation', 'parsigate' ) . '</a>',
                        ],
                        'api_token'          => [
                            'title'       => __( 'IranDargah production API token', 'parsigate' ),
                            'type'        => 'password',
                            'default'     => '',
                            'description' => __( 'Enter the production token from the IranDargah panel.', 'parsigate' ),
                            'class'       => 'pg-ltr-input',
                        ],
                        'sandbox_token'      => [
                            'title'       => __( 'IranDargah sandbox API token', 'parsigate' ),
                            'type'        => 'password',
                            'default'     => '',
                            'description' => __( 'Enter a separate sandbox token from IranDargah.', 'parsigate' ),
                            'class'       => 'pg-ltr-input',
                        ],
                        'secret_key'         => [
                            'title'       => __( 'IranDargah production signing key', 'parsigate' ),
                            'type'        => 'password',
                            'default'     => '',
                            'description' => __( 'Optional signing key for terminals with request signing enabled.', 'parsigate' ),
                            'class'       => 'pg-ltr-input',
                        ],
                        'sandbox_secret_key' => [
                            'title'       => __( 'IranDargah sandbox signing key', 'parsigate' ),
                            'type'        => 'password',
                            'default'     => '',
                            'description' => __( 'Optional signing key for terminals with request signing enabled.', 'parsigate' ),
                            'class'       => 'pg-ltr-input',
                        ],
                        'signature_version'  => [
                            'title'       => __( 'IranDargah signature version', 'parsigate' ),
                            'type'        => 'select',
                            'default'     => '2',
                            'options'     => [
                                '1' => '1',
                                '2' => '2'
                            ],
                            'description' => __( 'Version 2 includes a unique nonce in the request signature.', 'parsigate' ),
                            'class'       => 'wc-enhanced-select',
                        ],
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {
                        if ($order->get_payment_method() !== 'irandargah' || !$order->needs_payment() || $order->is_paid() || !$order->get_order_key()
                            || !preg_match('/^[0-9]+(?:\.0+)?$/D', (string)$order->get_total())
                            || !in_array(strtolower($order->get_currency()), ['irr', 'rial', 'ریال', 'irt', 'toman', 'iran toman', 'iranian toman', 'iran-toman', 'iran_toman', 'تومان', 'تومان ایران', 'irhr', 'irht'], true)) {
                            return new \WP_Error('parsigate_irandargah_review', __('IranDargah payment requires review before continuing.', 'parsigate'));
                        }

                        $sandbox = ($option['sandbox'] ?? 'no') === 'yes';
                        return [
                            'environment' => $sandbox ? 'sandbox' : 'production',
                            'token' => $option[$sandbox ? 'sandbox_token' : 'api_token'] ?? '',
                            'secret_key' => $option[$sandbox ? 'sandbox_secret_key' : 'secret_key'] ?? '',
                            'signature_version' => $option['signature_version'] ?? '2',
                            'amount' => $amount,
                            'order_id' => 'pg-' . substr(hash('sha256', home_url('/')), 0, 12) . '-' . $order->get_id(),
                            'callback_url' => $callback_url,
                            'idempotency_key' => hash('sha256', 'irandargah:' . $order->get_order_key())
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {
                        $authority = $request['post']['authority'] ?? '';
                        if (!IranDargah::valid_authority($authority) || !Gateways::is_issued_for_order($order, $authority)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        if (!$order->needs_payment() || !in_array($request['post']['status_code'] ?? null, ['201', '100', 201, 100], true)
                            || ($request['post']['order_id'] ?? null) !== 'pg-' . substr(hash('sha256', home_url('/')), 0, 12) . '-' . $order->get_id()
                            || !preg_match('/^[0-9]+(?:\.0+)?$/D', (string)$order->get_total())
                            || !in_array(strtolower($order->get_currency()), ['irr', 'rial', 'ریال', 'irt', 'toman', 'iran toman', 'iranian toman', 'iran-toman', 'iran_toman', 'تومان', 'تومان ایران', 'irhr', 'irht'], true)) {
                            return new \WP_Error('parsigate_irandargah_review', __('IranDargah payment requires review before continuing.', 'parsigate'));
                        }

                        $sandbox = ($option['sandbox'] ?? 'no') === 'yes';
                        return [
                            'environment' => $sandbox ? 'sandbox' : 'production',
                            'token' => $option[$sandbox ? 'sandbox_token' : 'api_token'] ?? '',
                            'secret_key' => $option[$sandbox ? 'sandbox_secret_key' : 'secret_key'] ?? '',
                            'signature_version' => $option['signature_version'] ?? '2',
                            'authority' => $authority,
                            'amount' => $amount
                        ];
                    }
                ],
            ],
            'paystar' => [
                'title' => __('PayStar', 'parsigate'),
                'class' => PayStar::class,
                'website' => 'paystar.ir',
                'type' => 'intermediary',
                'requirement' => (!function_exists('hash_hmac') ? __("Note: To activate the Gateway, the Hash (hash_hmac) module must be enabled in your host's PHP settings.", "parsigate") : ''),
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'settings' => [
                        'gateway_id' => [
                            'title' => __('Gateway ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway ID', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'sign_key' => [
                            'title' => __('Sign Key', 'parsigate'),
                            'type' => 'textarea',
                            'default' => '',
                            'description' => __('Please enter the sign key', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $name = $order->get_billing_company();
                        if (!empty($order->get_billing_first_name()) || !empty($order->get_billing_last_name())) {
                            $name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
                        }

                        $mobile = '';
                        $billing_phone = eng_number($order->get_billing_phone());
                        if (!empty($billing_phone) and preg_match('/^09\d{9}$/', $mobile)) {
                            $mobile = $billing_phone;
                        }

                        return [
                            'sign_key' => $option['sign_key'] ?? '',
                            'gateway_id' => $option['gateway_id'] ?? '',
                            'amount' => $amount,
                            'order_id' => $order->get_id(),
                            'callback' => $callback_url,
                            'description' => WooCommerce::get_order_description($order, 'paystar'),
                            'name' => $name,
                            'mobile' => $mobile
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $status = isset($request['post']['status']) ? sanitize_text_field($request['post']['status']) : '';
                        $card_number = isset($request['post']['card_number']) ? sanitize_text_field($request['post']['card_number']) : '';
                        $tracking_code = isset($request['post']['tracking_code']) ? sanitize_text_field($request['post']['tracking_code']) : '';
                        $ref_num = isset($request['post']['ref_num']) ? sanitize_text_field($request['post']['ref_num']) : '';

                        return [
                            'sign_key' => $option['sign_key'] ?? '',
                            'gateway_id' => $option['gateway_id'] ?? '',
                            'amount' => $amount,
                            'status' => $status,
                            'card_number' => $card_number,
                            'tracking_code' => $tracking_code,
                            'ref_num' => $ref_num
                        ];
                    }
                ]
            ],
            'novinopay' => [
                'title' => __('NovinoPay', 'parsigate'),
                'class' => NovinoPay::class,
                'website' => 'novinopay.com',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'settings' => [
                        'merchant_id' => [
                            'title' => __('Merchant ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway merchant id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $name = $order->get_billing_company();
                        if (!empty($order->get_billing_first_name()) || !empty($order->get_billing_last_name())) {
                            $name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
                        }

                        $mobile = '';
                        $billing_phone = eng_number($order->get_billing_phone());
                        if (!empty($billing_phone) and preg_match('/^09\d{9}$/', $mobile)) {
                            $mobile = $billing_phone;
                        }

                        return [
                            'merchant_id' => ($option['merchant_id'] ?? ''),
                            'amount' => $amount,
                            'callback_url' => $callback_url,
                            'callback_method' => 'GET',
                            'invoice_id' => (string)$order->get_id(),
                            'description' => WooCommerce::get_order_description($order, 'novinopay'),
                            "plugin" => "ParsiGate",
                            'name' => $name,
                            'mobile' => $mobile
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $PaymentStatus = isset($request['get']['PaymentStatus']) ? sanitize_text_field($request['get']['PaymentStatus']) : '';
                        $Authority = isset($request['get']['Authority']) ? sanitize_text_field($request['get']['Authority']) : '';
                        $InvoiceID = isset($request['get']['InvoiceID']) ? sanitize_text_field($request['get']['InvoiceID']) : '';

                        return [
                            'merchant_id' => ($option['merchant_id'] ?? ''),
                            'amount' => $amount,
                            'PaymentStatus' => $PaymentStatus,
                            'Authority' => $Authority,
                            'InvoiceID' => $InvoiceID,
                        ];
                    }
                ]
            ],
            'sepal' => [
                'title' => __('Sepal', 'parsigate'),
                'class' => Sepal::class,
                'website' => 'sepal.ir',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => true,
                    'settings' => [
                        'apiKey' => [
                            'title' => __('apiKey', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway apiKey.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $name = $order->get_billing_company();
                        if (!empty($order->get_billing_first_name()) || !empty($order->get_billing_last_name())) {
                            $name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
                        }

                        $mobile = '';
                        $billing_phone = eng_number($order->get_billing_phone());
                        if (!empty($billing_phone) and preg_match('/^09\d{9}$/', $mobile)) {
                            $mobile = $billing_phone;
                        }

                        return [
                            'sandbox' => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            'apiKey' => ($option['apiKey'] ?? ''),
                            'amount' => $amount,
                            'callbackUrl' => $callback_url,
                            'invoiceNumber' => (string)$order->get_id(),
                            'callbackMethod' => 'post',
                            'payerName' => $name,
                            'payerMobile' => $mobile,
                            'description' => WooCommerce::get_order_description($order, 'sepal')
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $status = isset($request['post']['status']) ? sanitize_text_field($request['post']['status']) : '';
                        $paymentNumber = isset($request['post']['paymentNumber']) ? sanitize_text_field($request['post']['paymentNumber']) : '';
                        $invoiceNumber = isset($request['post']['invoiceNumber']) ? sanitize_text_field($request['post']['invoiceNumber']) : '';
                        $referenceNumber = isset($request['post']['referenceNumber']) ? sanitize_text_field($request['post']['referenceNumber']) : '';

                        return [
                            'sandbox' => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            'apiKey' => ($option['apiKey'] ?? ''),
                            'status' => $status,
                            'paymentNumber' => $paymentNumber,
                            'invoiceNumber' => $invoiceNumber,
                            'referenceNumber' => $referenceNumber
                        ];
                    }
                ]
            ],
            'aqayepardakht' => [
                'title' => __('AqayePardakht', 'parsigate'),
                'class' => AqayePardakht::class,
                'website' => 'aqayepardakht.ir',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => true,
                    'settings' => [
                        'pin' => [
                            'title' => __('Pin', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            "sandbox" => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            'pin' => $option['pin'],
                            'amount' => $amount,
                            'callback' => $callback_url,
                            'invoice_id' => $order->get_id(),
                            'mobile' => trim($order->get_billing_phone()),
                            'email' => $order->get_billing_email(),
                            'description' => WooCommerce::get_order_description($order, 'aqayepardakht')
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $status = (isset($request['post']['status']) ? sanitize_text_field($request['post']['status']) : '');
                        $transid = (isset($request['post']['transid']) ? sanitize_text_field($request['post']['transid']) : '');

                        // Must be the payment started for this order (see is_issued_for_order)
                        if ($transid !== '' && !Gateways::is_issued_for_order($order, $transid)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'sandbox' => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            'pin' => $option['pin'],
                            'status' => $status,
                            'amount' => $amount,
                            'transid' => $transid,
                        ];
                    }
                ]
            ],
            'shepa' => [
                'title' => __('Shepa', 'parsigate'),
                'class' => Shepa::class,
                'website' => 'shepa.com',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => true,
                    'settings' => [
                        'token' => [
                            'title' => __('API Token', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            "sandbox" => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            'api' => $option['token'],
                            'amount' => $amount,
                            'callback' => $callback_url,
                            'mobile' => trim($order->get_billing_phone()),
                            'email' => $order->get_billing_email(),
                            'description' => WooCommerce::get_order_description($order, 'shepa')
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $status = (isset($request['get']['status']) ? sanitize_text_field($request['get']['status']) : '');
                        $token = (isset($request['get']['token']) ? sanitize_text_field($request['get']['token']) : '');

                        // Must be the payment started for this order (see is_issued_for_order)
                        if ($token !== '' && !Gateways::is_issued_for_order($order, $token)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'sandbox' => isset($option['sandbox']) and $option['sandbox'] == 'yes',
                            'api' => $option['token'],
                            'amount' => $amount,
                            'token' => $token,
                            'status' => $status
                        ];
                    }
                ]
            ],
            'jibit' => [
                'title' => __('Jibit', 'parsigate'),
                'class' => Jibit::class,
                'website' => 'jibit.ir',
                'type' => 'intermediary',
                'usage' => ['woocommerce'],
                'auth' => function ($option, $class, $args) {

                    $tokens = new Tokens('jibit');
                    if (!$tokens->is_valid()) {

                        $token = $class->call('token', [
                            'apiKey' => $option['apiKey'],
                            'secretKey' => $option['secretKey']
                        ]);
                        if ($token['success'] === false) {
                            return new \WP_Error('invalid_token', $token['message']);
                        }

                        $access_token = $token['data']['accessToken'];
                        $tokens->store($access_token, (int)(HOUR_IN_SECONDS * 20));
                    } else {

                        $access_token = $tokens->get_value();
                    }

                    return $access_token;
                },
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'apiKey' => [
                            'title' => __('apiKey', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway apiKey.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'secretKey' => [
                            'title' => __('secretKey', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway secretKey.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $tokens = new Tokens('jibit');
                        $args = [
                            'token' => $tokens->get_value(),
                            'amount' => $amount,
                            'currency' => 'IRR',
                            'wage' => 0,
                            'description' => WooCommerce::get_order_description($order, 'jibit'),
                            'callbackUrl' => $callback_url,
                            'clientReferenceNumber' => $order->get_id()
                        ];

                        // userIdentifier
                        $user_id = (int)$order->get_user_id();
                        if ($user_id > 0) {
                            $user = get_userdata($user_id);
                            if ($user) {
                                $args['userIdentifier'] = $user->user_login;
                            }
                        }

                        // Mobile
                        $mobile = eng_number($order->get_billing_phone());
                        if (!empty($mobile) and preg_match('/^09[0-9]{9}/i', $mobile)) {
                            $args['payerMobileNumber'] = $mobile;
                            $args['checkPayerMobileNumber'] = true;
                        }

                        // Return
                        return $args;
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $status = (isset($request['post']['status']) ? sanitize_text_field($request['post']['status']) : '');
                        $purchaseId = (isset($request['post']['purchaseId']) ? sanitize_text_field($request['post']['purchaseId']) : '');

                        // The purchase must be the one created for this order
                        $authority = (string)$order->get_meta('authority', true);
                        if (empty($purchaseId) || empty($authority) || !hash_equals($authority, (string)$purchaseId)) {
                            return new \WP_Error(
                                'invalid_jibit_callback',
                                __('Invalid Jibit callback.', 'parsigate')
                            );
                        }

                        // Get Token
                        $tokens = new Tokens('jibit');

                        // Return
                        return [
                            'token' => $tokens->get_value(),
                            'status' => $status,
                            'purchaseId' => $purchaseId
                        ];
                    }
                ]
            ],

            // Installment Gateway
            'snapppay' => [
                'title' => __('SnappPay', 'parsigate'),
                'class' => SnappPay::class,
                'website' => 'snapppay.ir',
                'type' => 'installment',
                'usage' => ['woocommerce'],
                'auth' => function ($option, $class, $args) {

                    $tokens = new Tokens('snapppay');
                    if (!$tokens->is_valid()) {

                        $token = $class->call('token', [
                            'client_id' => $option['client_id'],
                            'client_secret' => $option['client_secret'],
                            'username' => $option['username'],
                            'password' => $option['password']
                        ]);
                        if ($token['success'] === false) {
                            return new \WP_Error('invalid_token', $token['message']);
                        }

                        $access_token = $token['data']['access_token'];
                        $tokens->store($access_token, MINUTE_IN_SECONDS * 30);
                    } else {
                        $access_token = $tokens->get_value();
                    }

                    return $access_token;
                },
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'client_id' => [
                            'title' => __('Client ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway client id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'client_secret' => [
                            'title' => __('Client Secret', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway client secret.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'username' => [
                            'title' => __('Username', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway username.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'password' => [
                            'title' => __('Password', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway password.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        // Mobile: SnappPay expects +98XXXXXXXXXX. Like SnappPay's own plugin, it is
                        // only sent when it is a valid Iranian mobile; SnappPay asks for it otherwise.
                        $mobile = SnappPay::normalize_mobile((string)$order->get_billing_phone());

                        // Get Token
                        $tokens = new Tokens('snapppay');

                        // All amounts are whole Rials. $amount is already converted to Rial.
                        $to_rial = function ($value) use ($order) {
                            return (int)round((float)WooCommerce::price((float)$value, $order, 'snapppay'));
                        };

                        $amount = (int)round((float)$amount);
                        $discount = $to_rial($order->get_discount_total());

                        // Cart items: unit price before discount (the discount is sent separately)
                        $items = [];
                        foreach ($order->get_items() as $item) {
                            $product = $item->get_product();
                            $count = max(1, (int)$item->get_quantity());
                            $category = __('General', 'parsigate');
                            $product_id = $product ? $product->get_id() : (int)$item->get_product_id();
                            $category_ids = $product ? $product->get_category_ids() : [];
                            if (empty($category_ids) && $product && $product->get_parent_id()) {
                                $parent = wc_get_product($product->get_parent_id());
                                $category_ids = $parent ? $parent->get_category_ids() : [];
                            }
                            if (!empty($category_ids)) {
                                $term = get_term((int)$category_ids[0], 'product_cat');
                                if ($term && !is_wp_error($term)) {
                                    $category = $term->name;
                                }
                            }

                            $items[] = [
                                'id' => (int)$product_id,
                                'name' => wp_strip_all_tags($item->get_name()),
                                'count' => $count,
                                'amount' => (int)round($to_rial($item->get_subtotal()) / $count),
                                'category' => $category,
                            ];
                        }

                        $tax = $to_rial($order->get_total_tax());
                        $shipping = $to_rial($order->get_shipping_total());

                        // Same structure as SnappPay's official WooCommerce plugin (v1.4.1):
                        // totalAmount is the order total, the discount is sent separately.
                        $cart = [
                            'cartId' => (int)$order->get_id(),
                            'cartItems' => $items,
                            'isShipmentIncluded' => $shipping > 0,
                            'shippingAmount' => $shipping,
                            'isTaxIncluded' => $tax > 0,
                            'taxAmount' => $tax,
                            'totalAmount' => $amount,
                        ];

                        // Return
                        return [
                            'access_token' => $tokens->get_value(),
                            'username' => $option['username'],
                            'amount' => $amount,
                            'mobile' => $mobile,
                            'paymentMethodTypeDto' => 'INSTALLMENT',
                            'transactionId' => time() . '-' . $order->get_id(),
                            'returnURL' => $callback_url,
                            // cartList is a list of carts, not a single cart object
                            'cartList' => [$cart],
                            'discountAmount' => $discount
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $state = (isset($request['post']['state']) ? sanitize_text_field($request['post']['state']) : '');

                        // Get Token
                        $tokens = new Tokens('snapppay');

                        // Return
                        return [
                            'access_token' => $tokens->get_value(),
                            'state' => $state,
                            'paymentToken' => $order->get_meta('authority', true, '')
                        ];
                    }
                ]
            ],
            'digipay' => [
                'title' => __('DigiPay', 'parsigate'),
                'class' => DigiPay::class,
                'website' => 'mydigipay.com',
                'type' => 'installment',
                'usage' => ['woocommerce'],
                'auth' => function ($option, $class, $args) {

                    $tokens = new Tokens('digipay');
                    if (!$tokens->is_valid()) {

                        $token = $class->call('token', [
                            'username' => $option['username'],
                            'password' => $option['password'],
                            'client_id' => $option['client_id'],
                            'client_secret' => $option['client_secret']
                        ]);
                        if ($token['success'] === false) {
                            return new \WP_Error('invalid_token', $token['message']);
                        }

                        $access_token = $token['data']['access_token'];
                        $tokens->store($access_token, (int)$token['data']['expires_in']);
                    } else {

                        $access_token = $tokens->get_value();
                    }

                    return $access_token;
                },
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'client_id' => [
                            'title' => __('Client ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway client id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'client_secret' => [
                            'title' => __('Client Secret', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway client secret.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'username' => [
                            'title' => __('Username', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway username.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'password' => [
                            'title' => __('Password', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway password.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        $tokens = new Tokens('digipay');
                        return [
                            'token' => $tokens->get_value(),
                            'amount' => $amount,
                            'cellNumber' => trim($order->get_billing_phone()),
                            'providerId' => $order->get_id(),
                            'callbackUrl' => $callback_url
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $type = (isset($request['post']['type']) ? sanitize_text_field($request['post']['type']) : '');
                        $trackingCode = (isset($request['post']['trackingCode']) ? sanitize_text_field($request['post']['trackingCode']) : '');

                        // Get Token
                        $tokens = new Tokens('digipay');

                        // Return
                        return [
                            'token' => $tokens->get_value(),
                            'trackingCode' => $trackingCode,
                            'type' => $type,
                            'order_id' => (string)$order->get_id(),
                            'amount' => $amount,
                        ];
                    },
                    'completed' => function ($order, $transaction_id, $verify) {

                        $meta_data = [];

                        foreach (['rrn', 'pspCode', 'pspName', 'fpCode', 'fpName'] as $Key) {
                            if (isset($verify['data'][$Key])) {
                                $meta_data[$Key] = $verify['data'][$Key];
                            }
                        }

                        if (!empty($meta_data)) {
                            foreach ($meta_data as $key => $value) {
                                $order->update_meta_data($key, $value);
                            }
                            $order->save();
                        }
                    }
                ]
            ],
            'azkivam' => [
                'title' => __('Azkivam', 'parsigate'),
                'class' => Azkivam::class,
                'website' => 'azkivam.com',
                'type' => 'installment',
                'usage' => ['woocommerce'],
                'requirement' => (Utility::is_enable_open_ssl() === false ? __("Note: To activate the Gateway, the OpenSSL module must be enabled in your host's PHP settings.", "parsigate") : ''),
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'terminal_id' => [
                            'title' => __('Terminal No.', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __("Please enter the gateway terminal number.", "parsigate"),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'api_key' => [
                            'title' => __('API Key', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway api key.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'api_url' => [
                            'title' => __('API Url', 'parsigate'),
                            'type' => 'text',
                            'default' => 'https://api.azkiloan.com',
                            'description' => __('Please enter the gateway api url.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        // Get Mobile Number
                        $mobile = eng_number($order->get_billing_phone());

                        // Items
                        $items = [];
                        for ($index = 0; $index < count($order->get_items()); $index++) {
                            $key = array_keys($order->get_items())[$index];
                            $value = $order->get_items()[$key];

                            $items[] = array(
                                'name' => $value->get_name(),
                                'url' => get_permalink($value->get_product_id()),
                                'count' => $value->get_quantity(),
                                'amount' => WooCommerce::price($value->get_total(), $order, 'azkivam') / $value->get_quantity()
                            );
                        }

                        if (0 < WC()->cart->get_shipping_total()) {
                            $items[] = array(
                                'name' => __('Shipping Cost', 'parsigate'),
                                'url' => home_url(),
                                'count' => 1,
                                'amount' => WooCommerce::price(intval(WC()->cart->get_shipping_total()), $order, 'azkivam')
                            );
                        }

                        // Return
                        return [
                            'api_url' => $option['api_url'],
                            'api_key' => $option['api_key'],
                            'MerchantId' => $option['terminal_id'],
                            'amount' => $amount,
                            'redirect_uri' => $callback_url,
                            'fallback_uri' => $callback_url,
                            'provider_id' => $order->get_id() . wp_rand(100000000, 999999999),
                            'mobile_number' => (!empty($mobile)) ? (preg_match('/^09[0-9]{9}/i', $mobile) ? $mobile : '') : '',
                            'items' => $items
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $status = (isset($request['get']['status']) ? sanitize_text_field($request['get']['status']) : '');
                        $ticketId = (isset($request['get']['ticketId']) ? sanitize_text_field($request['get']['ticketId']) : '');

                        // Must be the payment started for this order (see is_issued_for_order)
                        if ($ticketId !== '' && !Gateways::is_issued_for_order($order, $ticketId)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'api_url' => $option['api_url'],
                            'api_key' => $option['api_key'],
                            'MerchantId' => $option['terminal_id'],
                            'status' => $status,
                            'ticket_id' => $ticketId,
                        ];
                    }
                ]
            ],
            'tara' => [
                'title' => __('Tara', 'parsigate'),
                'class' => Tara::class,
                'website' => 'tara360.ir',
                'type' => 'installment',
                'usage' => ['woocommerce'],
                'auth' => function ($option, $class, $args) {

                    $tokens = new Tokens('tara');
                    if (!$tokens->is_valid()) {

                        $token = $class->call('token', [
                            'username' => $option['username'],
                            'password' => $option['password']
                        ]);
                        if ($token['success'] === false) {
                            return new \WP_Error('invalid_token', $token['message']);
                        }

                        $access_token = $token['data']['access_token'];
                        $tokens->store($access_token, MINUTE_IN_SECONDS * 30);
                    } else {

                        $access_token = $tokens->get_value();
                    }

                    return $access_token;
                },
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'merchant_id' => [
                            'title' => __('Merchant ID', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway merchant id.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'username' => [
                            'title' => __('Username', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway username.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ],
                        'password' => [
                            'title' => __('Password', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => __('Please enter the gateway password.', 'parsigate'),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        // Mobile
                        $mobile = $order->get_billing_phone();
                        if (empty($mobile)) {
                            return new \WP_Error('invalid_token', __('mobile is required !', 'parsigate'));
                        }

                        // Get Token
                        $tokens = new Tokens('tara');

                        // Invoices Items
                        $invoice_items = [];
                        $cart = WC()->cart->get_cart();
                        if ($cart && count($cart) > 0) {
                            foreach ($cart as $item) {
                                $product = new \stdClass();
                                $product->name = $item['data']->get_title();
                                $product->code = $item['product_id'];
                                $product->count = $item['quantity'];
                                $product->unit = 5;
                                $product->fee = WooCommerce::price(intval($item['data']->get_price()), $order);
                                $product->data = '#' . $order->get_id();
                                $invoice_items[] = $product;
                            }
                        }
                        if (count($invoice_items) === 0) {
                            $product = new \stdClass();
                            $product->name = __('Buy online from: ', 'parsigate') . get_bloginfo();
                            $product->code = 1;
                            $product->count = 1;
                            $product->unit = 5;
                            $product->fee = $amount;
                            $product->group = "26";
                            $product->groupTitle = __('Other', 'parsigate');
                            $product->data = '#' . $order->get_id();
                            $invoice_items[] = $product;
                        }

                        $vat_amount = WooCommerce::price((float)$order->get_total_tax(), $order);
                        $ship_total = (float)$order->get_shipping_total();
                        $ship_method = $order->get_shipping_method();
                        if ($ship_total > 0) {
                            $shipping_item = new \stdClass();
                            $shipping_item->name = __('Shipping Cost', 'parsigate') . (!empty($ship_method) ? ' (' . $ship_method . ')' : '');
                            $shipping_item->code = 999001;
                            $shipping_item->count = 1;
                            $shipping_item->unit = 5;
                            $shipping_item->fee = WooCommerce::price((int)$ship_total, $order);
                            $shipping_item->group = "40";
                            $shipping_item->groupTitle = __('Shipping', 'parsigate');
                            $shipping_item->data = '#' . $order->get_id();;
                            $invoice_items[] = $shipping_item;
                        }

                        // Return
                        return [
                            'access_token' => $tokens->get_value(),
                            'username' => $option['username'],
                            'additionalData' => WooCommerce::get_order_description($order, 'tara'),
                            'mobile' => $mobile,
                            'callBackUrl' => $callback_url,
                            'amount' => $amount,
                            'vat' => $vat_amount,
                            'serviceAmountList' => [
                                [
                                    'serviceId' => $option['merchant_id'],
                                    'amount' => $amount,
                                ]
                            ],
                            'taraInvoiceItemList' => $invoice_items,
                            'ip' => Utility::ip()
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $token = (isset($request['post']['token']) ? sanitize_text_field($request['post']['token']) : '');
                        $result = (isset($request['post']['result']) ? sanitize_text_field($request['post']['result']) : '');
                        $channelRefNumber = (isset($request['post']['channelRefNumber']) ? sanitize_text_field($request['post']['channelRefNumber']) : '');

                        // Must be the payment started for this order (see is_issued_for_order)
                        if ($token !== '' && !Gateways::is_issued_for_order($order, $token)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        // Get Token
                        $tokens = new Tokens('tara');

                        // Return
                        return [
                            'access_token' => $tokens->get_value(),
                            'token' => $token,
                            'result' => $result,
                            'channelRefNumber' => $channelRefNumber,
                            'ip' => Utility::ip()
                        ];
                    }
                ]
            ],
            'zarinplus' => [
                'title' => __('ZarinPlus', 'parsigate'),
                'class' => ZarinPlus::class,
                'website' => 'zarinplus.com',
                'type' => 'installment',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'settings' => [
                        'token' => [
                            'title' => __('Merchant token', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'description' => apply_filters('parsigate_zarinplus_token_description', __('Please enter the gateway merchant token.', 'parsigate')),
                            'desc_tip' => false,
                            'class' => 'pg-ltr-input'
                        ]
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            'amount' => $amount,
                            'cancel' => wc_get_checkout_url(),
                            'success' => $callback_url,
                            'item' => WooCommerce::get_order_description($order, 'zarinplus'),
                            'cellphone' => $order->get_billing_phone(),
                            'email' => $order->get_billing_email(),
                            'token' => $option['token'],
                            'gateway_slug' => 'zarinplus'
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $authority = (isset($request['get']['authority']) ? sanitize_text_field($request['get']['authority']) : '');

                        // Must be the payment started for this order (see is_issued_for_order)
                        if ($authority !== '' && !Gateways::is_issued_for_order($order, $authority)) {
                            return Gateways::not_issued_for_order_error();
                        }

                        return [
                            'authority' => $authority,
                            "token" => $option['token'],
                            "amount" => $amount
                        ];
                    }
                ]
            ],

            // Offline Gateway
            'cardtocard' => [
                'title' => __('Card To Card', 'parsigate'),
                'class' => CardToCard::class,
                'website' => '',
                'type' => 'offline',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'sandbox' => false,
                    'settings' => [
                        'account_name' => array(
                            'title' => __('Full Name / Company Name', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                        ),
                        'bank_name' => array(
                            'title' => __('Bank Name', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                        ),
                        'bank_account' => array(
                            'title' => __('Bank Account Number', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'class' => 'pg-ltr-input'
                        ),
                        'iban' => array(
                            'title' => __('IBAN', 'parsigate'),
                            'type' => 'text',
                            'description' => __('Example: IR...', 'parsigate'),
                            'default' => '',
                            'class' => 'pg-ltr-input'
                        ),
                        'card_number' => array(
                            'title' => __('Card Number', 'parsigate'),
                            'type' => 'text',
                            'default' => '',
                            'class' => 'pg-ltr-input'
                        ),
                        'max_file_size' => array(
                            'title' => __('Max Image size (MB)', 'parsigate'),
                            'type' => 'text',
                            'default' => '5',
                            'class' => 'pg-ltr-input'
                        ),
                        'instructions' => array(
                            'title' => __('Instructions for the Information Form', 'parsigate'),
                            'type' => 'textarea',
                            'default' => __('Please transfer the desired amount using the bank information below, then attach the payment receipt.', 'parsigate'),
                            'desc_tip' => false,
                        ),
                        'success_message' => array(
                            'title' => __('Message After Receipt Submission', 'parsigate'),
                            'type' => 'textarea',
                            'default' => __('Your payment information has been received and will be reviewed shortly.', 'parsigate'),
                            'desc_tip' => false,
                        )
                    ],
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            "authority" => $order->get_id(),
                            "redirect" => $callback_url,
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        return [
                            'transaction_id' => '',
                        ];
                    }
                ]
            ],
            'test' => [
                'title' => __('Test Gateway', 'parsigate'),
                'class' => Test::class,
                'website' => 'wp-parsi.com',
                'type' => 'offline',
                'usage' => ['woocommerce'],
                'woocommerce' => [
                    'pay' => function ($amount, $order, $option, $callback_url, $class) {

                        return [
                            "order_id" => $order->get_id(),
                            "callback_url" => $callback_url,
                        ];
                    },
                    'verify' => function ($amount, $order, $option, $class, $request) {

                        $status = (isset($request['get']['status']) ? sanitize_text_field($request['get']['status']) : 'NOK');

                        return [
                            'status' => $status
                        ];
                    }
                ]
            ]
        ];

        return apply_filters('parsigate_gateways_list', $list);
    }

    /**
     * Whether a bank token/authority was issued for this order
     *
     * ParsiGate saves the authority of the payment it starts in the "authority" order
     * meta. Payments started by the old Parsi Date gateways saved their tokens in their
     * own meta (a list of tokens), which is checked too so those callbacks still work.
     *
     * @param \WC_Order $order Order
     * @param mixed $value Token/authority returned by the bank
     * @param string $legacy_meta_key Parsi Date meta key holding issued tokens
     *
     * @return bool
     */
    public static function is_issued_for_order($order, $value, string $legacy_meta_key = ''): bool
    {
        $value = is_scalar($value) ? trim((string)$value) : '';
        if ($value === '' || !is_object($order) || !method_exists($order, 'get_meta')) {
            return false;
        }

        $issued = [];

        $authority = $order->get_meta('authority', true);
        if (is_scalar($authority) && (string)$authority !== '') {
            $issued[] = trim((string)$authority);
        }

        if ($legacy_meta_key !== '') {
            $legacy = $order->get_meta($legacy_meta_key, true);
            $legacy = is_array($legacy) ? $legacy : [$legacy];
            foreach ($legacy as $token) {
                if (is_scalar($token) && (string)$token !== '') {
                    $issued[] = trim((string)$token);
                }
            }
        }

        return in_array($value, $issued, true);
    }

    /**
     * @return \WP_Error Error for a bank receipt that does not belong to the order
     */
    public static function not_issued_for_order_error(): \WP_Error
    {
        return new \WP_Error(
            'parsigate_not_issued_for_order',
            __('This payment does not belong to this order.', 'parsigate')
        );
    }

    public static function get($name)
    {
        $list = self::list();
        return apply_filters('parsigate_gateway', ($list[$name] ?? false), $name);
    }

    public static function enable($id): bool
    {
        $gateway_id = strtolower($id);
        $item = self::get($gateway_id);
        if (!$item) {
            return false;
        }

        if (isset($item['force_enable']) and $item['force_enable'] === true) {
            $enable = true;
        } else {
            $option = ParsiGateOption::get($gateway_id);
            $enable = ((int)$option == 1);
        }

        return apply_filters('parsigate_enable_gateway', $enable, $id);
    }

    public static function choices($type = null, $enable = null): array
    {
        $list = self::list();
        if (!is_null($type)) {
            $list = array_filter($list, function ($item) use ($type) {
                return $item['type'] == $type;
            });
        }
        $choices = [];

        foreach ($list as $id => $array) {
            // Check hidden Choices
            if (isset($array['hidden']) and $array['hidden'] === true) {
                continue;
            }

            // Check Enable
            if (is_bool($enable) and $enable === true and self::enable($id) === false) {
                continue;
            }

            $choices[$id] = $array['title'];
        }

        return $choices;
    }
}

new Gateways();