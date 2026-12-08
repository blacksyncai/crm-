<!DOCTYPE html>
<html>
<body style="margin: 0; padding: 0; background: #f4f5f7; font-family: -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1c2230;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #f4f5f7; padding: 32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 520px; background: #ffffff; border-radius: 14px; padding: 36px;">
                    <tr><td style="font-size: 14px; font-weight: 600; color: #6b7385; padding-bottom: 20px;">{{ config('app.name') }}</td></tr>
                    <tr><td style="font-size: 22px; font-weight: 700; padding-bottom: 10px;">@lang('workspace::app.team.mail.heading', ['app' => config('app.name')])</td></tr>
                    <tr><td style="font-size: 15px; line-height: 1.55; padding-bottom: 26px;">@lang('workspace::app.team.mail.body', ['name' => $inviterName, 'app' => config('app.name')])</td></tr>
                    <tr>
                        <td style="padding-bottom: 26px;">
                            <a href="{{ $url }}" style="display: inline-block; background: #2563eb; color: #ffffff; text-decoration: none; font-weight: 600; padding: 12px 22px; border-radius: 8px;">@lang('workspace::app.team.mail.button')</a>
                        </td>
                    </tr>
                    <tr><td style="font-size: 12.5px; color: #6b7385; line-height: 1.5;">@lang('workspace::app.team.mail.expires', ['date' => $invitation->expires_at->format('F j, Y')])<br><br><a href="{{ $url }}" style="color: #6b7385; word-break: break-all;">{{ $url }}</a></td></tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
