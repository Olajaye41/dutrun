<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Artwork Proof Ready for Approval</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#1e293b;-webkit-font-smoothing:antialiased;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background-color:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 10px 25px -5px rgba(0,0,0,0.08),0 8px 10px -6px rgba(0,0,0,0.04);border:1px solid #e2e8f0;">
                    
                    <!-- Top Brand Bar -->
                    <tr>
                        <td style="background-color:#ff4c00;height:6px;font-size:0;line-height:0;">&nbsp;</td>
                    </tr>

                    <!-- Header -->
                    <tr>
                        <td style="background-color:#0f172a;padding:28px 32px;text-align:center;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td align="center">
                                        <div style="display:inline-block;font-size:24px;font-weight:900;letter-spacing:-0.5px;color:#ffffff;">
                                            DUTRUN<span style="color:#ff4c00;">.</span>
                                        </div>
                                        <div style="font-size:12px;color:#94a3b8;letter-spacing:1.5px;text-transform:uppercase;margin-top:4px;font-weight:600;">
                                            Design &amp; Print Operations
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Body Content -->
                    <tr>
                        <td style="padding:36px 32px 28px;">
                            
                            <!-- Header Icon -->
                            <div style="text-align:center;margin-bottom:20px;">
                                <div style="display:inline-block;width:64px;height:64px;line-height:64px;border-radius:50%;background-color:#fff7ed;border:2px solid #fed7aa;text-align:center;">
                                    <span style="font-size:30px;line-height:64px;">🎨</span>
                                </div>
                            </div>

                            <h1 style="margin:0 0 8px;font-size:22px;font-weight:800;color:#0f172a;text-align:center;line-height:1.3;">
                                Artwork Proof Ready for Review!
                            </h1>
                            <p style="margin:0 0 24px;font-size:15px;color:#64748b;text-align:center;line-height:1.6;">
                                Hello <strong style="color:#0f172a;">{{ $customerName }}</strong>, our design team has prepared the artwork proof for your order. Please review and approve it so we can begin production.
                            </p>

                            <!-- Notice Banner -->
                            <div style="background-color:#fffbeb;border:1px solid #fef3c7;border-left:4px solid #f59e0b;border-radius:8px;padding:14px 16px;margin-bottom:24px;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                    <tr>
                                        <td style="vertical-align:top;width:24px;font-size:16px;">⏱️</td>
                                        <td style="padding-left:8px;font-size:13px;color:#92400e;line-height:1.5;">
                                            <strong>Fast Production Guarantee:</strong> Printing begins immediately once you approve the artwork.
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <!-- Job Details Card -->
                            <div style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:20px;margin-bottom:28px;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                    <tr>
                                        <td style="padding:6px 0;font-size:13px;color:#64748b;width:120px;">Job Number:</td>
                                        <td style="padding:6px 0;font-size:14px;font-weight:700;color:#0f172a;">
                                            <span style="background-color:#ffedd5;color:#c2410c;padding:3px 8px;border-radius:6px;font-family:Consolas,Monaco,monospace;">{{ $jobNo }}</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="padding:6px 0;font-size:13px;color:#64748b;">Job Title:</td>
                                        <td style="padding:6px 0;font-size:14px;font-weight:600;color:#334155;">{{ $jobTitle }}</td>
                                    </tr>
                                    @if(count($files) > 0)
                                    <tr>
                                        <td style="padding:6px 0;font-size:13px;color:#64748b;">Proofs Attached:</td>
                                        <td style="padding:6px 0;font-size:14px;font-weight:600;color:#334155;">{{ count($files) }} design file(s)</td>
                                    </tr>
                                    @endif
                                    @if(!empty($designerNotes))
                                    <tr>
                                        <td colspan="2" style="padding-top:12px;">
                                            <div style="background:#ffffff;border:1px solid #cbd5e1;border-left:3px solid #ff4c00;border-radius:6px;padding:10px 14px;font-size:13px;color:#334155;font-style:italic;">
                                                <strong>Designer's Note:</strong> "{{ $designerNotes }}"
                                            </div>
                                        </td>
                                    </tr>
                                    @endif
                                </table>
                            </div>

                            <!-- Action Steps Card -->
                            <div style="background-color:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:16px 20px;margin-bottom:28px;">
                                <div style="font-size:13px;font-weight:700;color:#0f172a;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:10px;">
                                    How to Review &amp; Approve:
                                </div>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                    <tr>
                                        <td style="padding:4px 0;font-size:13px;color:#475569;line-height:1.5;">
                                            <strong style="color:#027a48;">1.</strong> Click the button below to inspect high-resolution proofs.
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="padding:4px 0;font-size:13px;color:#475569;line-height:1.5;">
                                            <strong style="color:#027a48;">2.</strong> If everything is perfect, click <strong style="color:#027a48;">✓ Approve Artwork</strong>.
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="padding:4px 0;font-size:13px;color:#475569;line-height:1.5;">
                                            <strong style="color:#b45309;">3.</strong> Need changes? Click <strong style="color:#b45309;">✎ Request Revision</strong> or enter comments directly.
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <!-- Primary CTA Button -->
                            <div style="text-align:center;margin-bottom:28px;">
                                <a href="{{ $trackingUrl }}" target="_blank" style="display:inline-block;background-color:#ff4c00;color:#ffffff;font-size:16px;font-weight:700;text-decoration:none;padding:16px 36px;border-radius:10px;box-shadow:0 4px 14px rgba(255,76,0,0.35);letter-spacing:0.2px;">
                                    Review &amp; Approve Artwork &rarr;
                                </a>
                            </div>

                            <!-- Direct Link Fallback -->
                            <p style="margin:0 0 16px;font-size:12px;color:#94a3b8;text-align:center;line-height:1.5;">
                                If the button above does not work, copy and paste this link into your browser:<br>
                                <a href="{{ $trackingUrl }}" style="color:#ff4c00;word-break:break-all;font-size:11px;">{{ $trackingUrl }}</a>
                            </p>

                            <!-- WhatsApp Contact Banner -->
                            <div style="border-top:1px dashed #e2e8f0;padding-top:18px;text-align:center;">
                                <p style="margin:0;font-size:13px;color:#64748b;">
                                    Questions or urgent changes? Chat directly with our team on WhatsApp:<br>
                                    <a href="https://wa.me/2347074290975?text=Hi%20Dutrun%20Prints,%20I'm%20reviewing%20artwork%20for%20job%20{{ rawurlencode($jobNo) }}" target="_blank" style="color:#027a48;font-weight:700;text-decoration:none;display:inline-block;margin-top:6px;">
                                        💬 Chat on WhatsApp (+234 707 429 0975)
                                    </a>
                                </p>
                            </div>

                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#f8fafc;padding:24px 32px;text-align:center;border-top:1px solid #e2e8f0;">
                            <p style="margin:0 0 6px;font-size:13px;font-weight:700;color:#334155;">
                                Dutrun Prints &amp; Design Operations
                            </p>
                            <p style="margin:0 0 8px;font-size:12px;color:#94a3b8;line-height:1.5;">
                                Abuja, Nigeria · Phone: +234 707 429 0975 · Email: info@dutrun.com.ng
                            </p>
                            <p style="margin:0;font-size:11px;color:#cbd5e1;">
                                &copy; {{ date('Y') }} Dutrun Prints. All rights reserved.
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
