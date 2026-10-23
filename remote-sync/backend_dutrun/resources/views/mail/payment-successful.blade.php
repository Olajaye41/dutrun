<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment Successful!</title>
</head>
<body style="margin:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#252a31;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:28px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;box-shadow:0 8px 28px rgba(16,24,40,.12);">
                    <tr>
                        <td style="padding:36px 30px 30px;text-align:center;">
                            <div style="width:64px;height:64px;margin:0 auto 22px;border:6px solid #43b05c;border-radius:50%;box-sizing:border-box;color:#43b05c;font-size:42px;line-height:51px;font-weight:700;">✓</div>
                            <h1 style="margin:0 0 14px;font-size:28px;line-height:1.2;color:#252a31;">Payment Successful!</h1>
                            <p style="margin:0 0 28px;font-size:18px;line-height:1.55;color:#77818d;">Your order and design request have been received successfully.</p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 28px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;">
                                <tr>
                                    <td style="padding:18px 16px;text-align:center;">
                                        <p style="margin:0 0 5px;font-size:17px;color:#77818d;">Transaction ID</p>
                                        <p style="margin:0;font-size:20px;line-height:1.35;color:#252a31;font-family:Consolas,Monaco,monospace;word-break:break-word;">{{ $transactionId }}</p>
                                        <p style="margin:18px 0 5px;font-size:17px;color:#77818d;">Job Number</p>
                                        <p style="margin:0;font-size:20px;line-height:1.35;color:#252a31;font-family:Consolas,Monaco,monospace;word-break:break-word;">{{ $jobNo }}</p>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 24px;font-size:17px;line-height:1.55;color:#77818d;">Hello {{ $customerName }}, we have received your order details. You can chat with us on WhatsApp if you need to follow up.</p>
                            <a href="{{ $whatsappUrl }}" style="display:block;background:#050505;border-radius:8px;color:#ffffff;text-decoration:none;font-size:17px;font-weight:700;padding:16px 20px;">Chat on WhatsApp</a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 30px 26px;text-align:center;color:#98a2b3;font-size:12px;line-height:1.5;">
                            Dutrun Prints · Design, Branding &amp; Printing Operations
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
