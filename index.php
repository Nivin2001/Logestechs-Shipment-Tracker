<?php
/*
Plugin Name: Logestechs Shipment Tracker
Description: Track shipments via Logestechs API with shortcode [logestchs_tracking].
Version: 1.1
Author: Nevin
*/

if (!defined('ABSPATH')) exit; 

add_shortcode('logestchs_tracking', 'logestchs_tracking_shortcode');

function logestchs_tracking_shortcode() {
    ob_start();

    $tracking_number = '';
    $error_message = '';
    $tracking_result = null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logestchs_tracking_number'])) {
        $tracking_number = sanitize_text_field($_POST['logestchs_tracking_number']);
        if (!$tracking_number) {
            $error_message = 'Please enter a valid tracking number.';
        } else {
            $tracking_result = logestchs_get_tracking_info($tracking_number, $error_message);
        }
    }
    ?>

    <form method="post" style="margin-bottom:20px;">
        <label for="logestchs_tracking_number">Enter Tracking Number:</label><br>
        <input type="text" name="logestchs_tracking_number" id="logestchs_tracking_number" value="<?php echo esc_attr($tracking_number); ?>" required style="padding:8px; width:250px;">
        <input type="submit" value="Track Shipment" style="padding:8px 15px; margin-left:10px;">
    </form>

    <?php if ($error_message): ?>
        <div style="color:red; font-weight:bold;"><?php echo esc_html($error_message); ?></div>
    <?php elseif ($tracking_result): ?>
        <h3>Tracking Result for: <?php echo esc_html($tracking_number); ?></h3>

        <p><strong>Sender:</strong> <?php echo esc_html($tracking_result['sender']['name']); ?> | <?php echo esc_html($tracking_result['sender']['phone']); ?></p>
        <p><strong>Receiver:</strong> <?php echo esc_html($tracking_result['receiver']['name']); ?> | <?php echo esc_html($tracking_result['receiver']['phone']); ?></p>

        <h4>Products:</h4>
        <ul>
            <?php foreach ($tracking_result['products'] as $prod): ?>
                <li><?php echo esc_html($prod['name']); ?> - Quantity: <?php echo esc_html($prod['quantity']); ?> - COD: <?php echo esc_html($prod['cod']); ?></li>
            <?php endforeach; ?>
        </ul>

        <h4>Delivery History:</h4>
        <table border="1" cellpadding="8" cellspacing="0" style="border-collapse:collapse; width:100%;">
            <thead style="background:#f4f4f4;">
                <tr>
                    <th>Date</th>
                    <th>Location</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tracking_result['history'] as $event): ?>
                    <tr>
                        <td><?php echo esc_html(date('Y-m-d H:i', strtotime($event['deliveryDate']))); ?></td>
                        <td><?php echo esc_html($event['name']); ?></td>
                        <td><?php echo esc_html(translate_status($event['type'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <p><strong>Current Status:</strong> <?php echo esc_html(translate_status($tracking_result['status'])); ?></p>
        <p><strong>Expected Delivery:</strong> <?php echo esc_html(date('Y-m-d', strtotime($tracking_result['expected_delivery']))); ?></p>

    <?php endif;

    return ob_get_clean();
}

function logestchs_get_tracking_info($tracking_number, &$error) {
    $api_url = "https://apisv2.logestechs.com/api/guests/541/packages/tracking?isShowFullHistory=1&Language=En&barcode=" . urlencode($tracking_number);

    $response = wp_remote_get($api_url, [
        'timeout' => 10,
        'headers' => [
            'Accept' => 'application/json',
        ],
    ]);

    if (is_wp_error($response)) {
        $error = 'Failed to connect to the tracking service. Please try again later.';
        return null;
    }

    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);

    if ($code !== 200) {
        $error = "Tracking number not found or API error (HTTP code $code).";
        return null;
    }

    $data = json_decode($body, true);

    if (!$data || !isset($data['deliveryRoute'])) {
        $error = 'Invalid response from the tracking service.';
        return null;
    }

    return [
        'history' => $data['deliveryRoute'] ?? [],
        'status' => $data['status'] ?? '',
        'expected_delivery' => $data['expectedDeliveryDate'] ?? '',
        'sender' => [
            'name' => $data['senderFirstName'] . ' ' . ($data['senderLastName'] ?? ''),
            'phone' => $data['senderPhone'] ?? '',
        ],
        'receiver' => [
            'name' => $data['receiverFirstName'] . ' ' . ($data['receiverLastName'] ?? ''),
            'phone' => $data['receiverPhone'] ?? '',
        ],
        'products' => $data['packageItemsToDeliverList'] ?? [],
    ];
}

// دالة لترجمة حالة الشحنة
function translate_status($status_key) {
    $statuses = [
        'DRAFT' => 'Draft',
        'PENDING_CUSTOMER_CARE_APPROVAL' => 'Pending',
        'APPROVED_BY_CUSTOMER_CARE_AND_WAITING_FOR_DISPATCHER' => 'Being Processed',
        'CANCELLED' => 'Cancelled',
        'ASSIGNED_TO_DRIVER_AND_PENDING_APPROVAL' => 'Being Processed',
        'REJECTED_BY_DRIVER_AND_PENDING_MANGEMENT' => 'Being Processed',
        'ACCEPTED_BY_DRIVER_AND_PENDING_PICKUP' => 'Being Processed',
        'SCANNED_BY_DRIVER_AND_IN_CAR' => 'In Progress',
        'SCANNED_BY_HANDLER_AND_UNLOADED' => 'In Progress',
        'MOVED_TO_SHELF_AND_OUT_OF_HANDLER_CUSTODY' => 'In Progress',
        'OPENED_ISSUE_AND_WAITING_FOR_MANAGEMENT' => 'In Progress',
        'DELIVERED_TO_RECIPIENT' => 'Delivered',
        'POSTPONED_DELIVERY' => 'Postponed',
        'RETURNED_BY_RECIPIENT' => 'Returned',
        'COMPLETED' => 'Completed',
        'FAILED' => 'Failed',
        'RESOLVED_FAILURE' => 'Failed',
        'UNRESOLVED_FAILURE' => 'Failed',
        'TRANSFERRED_OUT' => 'In Progress',
        'PARTIALLY_DELIVERED' => 'Partially Delivered',
        'SWAPPED' => 'Swapped',
        'BROUGHT' => 'Brought',
        'DELIVERED_TO_SENDER' => 'Returned and received',
        'ARCHIVED' => 'Archived',
    ];

    return isset($statuses[$status_key]) ? $statuses[$status_key] : $status_key;
}
