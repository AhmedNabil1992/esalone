<?php

declare(strict_types=1);

namespace App\Services\Tenant\AgentBooking;

use App\Models\Tenant\Customer;
use App\Services\Tenant\GoogleWalletDesign;
use Illuminate\Support\Str;

final class AgentConnectLinks
{
    /**
     * @return array{
     *   shop_name: string,
     *   mcp_url: string,
     *   openapi_url: string,
     *   llms_url: string,
     *   public_page_url: string,
     *   safe_prompt: string,
     *   claude_url: string,
     *   chatgpt_custom_url: ?string,
     *   chatgpt_url: string,
     *   gemini_custom_url: ?string,
     *   gemini_url: string,
     *   ai_studio_url: string,
     *   cursor_url: string,
     *   vscode_url: string,
     *   wallet_connect_routes: array<string, string>
     * }
     */
    public static function forCustomer(?Customer $customer = null, ?string $walletToken = null): array
    {
        $shopName = GoogleWalletDesign::programTitle();
        $slug = Str::slug($shopName) ?: 'esalone-booking';

        $mcpUrl = url('/mcp/booking');
        $openApiUrl = url('/api/agent/v1/openapi.json');
        $llmsUrl = url('/llms.txt');
        $publicPageUrl = url('/ai-booking');

        if ($customer instanceof Customer) {
            $safePrompt = "أرغب في حجز موعد في {$shopName}. استخدم دليل الحجز الرسمي على الرابط {$llmsUrl} لعرض الخدمات والباكدجات والمواعيد المتاحة. اسمي {$customer->name} ورقم هاتفي المسجل {$customer->phone}، وعند تأكيد الحجز أرسل لي كود تأكيد عبر الواتساب (OTP) بدون الحاجة لمشاركة رمز PIN.";
        } else {
            $safePrompt = "أرغب في حجز موعد في {$shopName}. استخدم دليل الحجز الرسمي على الرابط {$llmsUrl} لعرض الخدمات والباكدجات والمواعيد المتاحة ثم ساعدني في الحجز بتأكيد الواتساب (OTP).";
        }

        $chatgptCustomUrl = AgentBookingSettings::customChatGptUrl();
        $geminiCustomUrl = AgentBookingSettings::customGeminiUrl();

        $claudeUrl = 'https://claude.ai/customize/connectors?modal=add-custom-connector&connectorName='
            .rawurlencode($shopName)
            .'&connectorUrl='
            .rawurlencode($mcpUrl);

        $chatgptUrl = $chatgptCustomUrl ?? ('https://chatgpt.com/?prompt='.rawurlencode($safePrompt));
        $geminiUrl = $geminiCustomUrl ?? 'https://gemini.google.com/app';
        $aiStudioUrl = 'https://aistudio.google.com/prompts/new_chat?prompt='.rawurlencode($safePrompt);

        $cursorConfig = base64_encode((string) json_encode([
            'type' => 'http',
            'url' => $mcpUrl,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $cursorUrl = 'cursor://anysphere.cursor-deeplink/mcp/install?name='.rawurlencode($slug).'&config='.rawurlencode($cursorConfig);

        $vscodeConfig = (string) json_encode([
            'name' => $slug,
            'type' => 'http',
            'url' => $mcpUrl,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $vscodeUrl = 'vscode:mcp/install?'.rawurlencode($vscodeConfig);

        $walletRoutes = [];
        if ($walletToken !== null) {
            foreach (['claude', 'chatgpt', 'gemini', 'ai_studio'] as $platform) {
                $walletRoutes[$platform] = route('tenant.wallet.ai-agent.connect', [
                    'token' => $walletToken,
                    'platform' => $platform,
                ], false);
            }
        }

        return [
            'shop_name' => $shopName,
            'mcp_url' => $mcpUrl,
            'openapi_url' => $openApiUrl,
            'llms_url' => $llmsUrl,
            'public_page_url' => $publicPageUrl,
            'safe_prompt' => $safePrompt,
            'claude_url' => $claudeUrl,
            'chatgpt_custom_url' => $chatgptCustomUrl,
            'chatgpt_url' => $chatgptUrl,
            'gemini_custom_url' => $geminiCustomUrl,
            'gemini_url' => $geminiUrl,
            'ai_studio_url' => $aiStudioUrl,
            'cursor_url' => $cursorUrl,
            'vscode_url' => $vscodeUrl,
            'wallet_connect_routes' => $walletRoutes,
        ];
    }

    public static function resolveExternalRedirect(string $platform, ?Customer $customer = null): ?string
    {
        $links = self::forCustomer($customer);

        return match ($platform) {
            'claude' => $links['claude_url'],
            'chatgpt' => $links['chatgpt_url'],
            'gemini' => $links['gemini_url'],
            'ai_studio' => $links['ai_studio_url'],
            default => null,
        };
    }
}
