<?php

namespace TypechoPlugin\WiAdmin\Services;

use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * AI 测评速览摘要服务（#17）
 * 兼容 DeepSeek / OpenAI `/chat/completions` 接口
 */
class AiSummaryService
{
    /**
     * Widget_Contents_Post_Edit::finishPublish 回调
     *
     * @param array $contents 文章数据
     * @param mixed $edit     编辑组件实例
     */
    public static function onPublish(array $contents, $edit): void
    {
        try {
            if ((string) Db::setting('ai_enabled', '0') !== '1') {
                return;
            }
            if ((string) Db::setting('ai_auto_on_publish', '0') !== '1') {
                return;
            }
            if (trim((string) Db::setting('ai_api_key', '')) === '') {
                return;
            }

            $type = (string) ($contents['type'] ?? 'post');
            $status = is_object($edit) && isset($edit->status) ? (string) $edit->status : 'publish';
            $password = trim((string) ($contents['password'] ?? ''));
            $cid = is_object($edit) && isset($edit->cid) ? (int) $edit->cid : 0;
            if ($cid <= 0 || $type !== 'post' || $status !== 'publish' || $password !== '') {
                return;
            }

            // 已有摘要时不自动覆盖，保护人工润色结果
            $existing = self::getPostSummary($cid);
            if ($existing !== '') {
                return;
            }

            $title = trim((string) ($contents['title'] ?? ''));
            $text = (string) ($contents['text'] ?? '');
            $res = self::generateForPost($cid, $title, $text);
            if (!$res['ok']) {
                Db::log('ai.error', 'cid:' . $cid, substr((string) $res['message'], 0, 240), 0, 'system');
            }
        } catch (\Throwable $e) {
            Db::log('ai.error', 'publish', substr($e->getMessage(), 0, 240), 0, 'system');
        }
    }

    /**
     * 生成（或重新生成）单篇文章的 AI 测评速览摘要
     * 若传入有效的 $cid，会自动写入 table.fields(name='ai_summary')
     */
    public static function generateForPost(int $cid, string $title = '', string $content = ''): array
    {
        if ((string) Db::setting('ai_enabled', '0') !== '1') {
            return ['ok' => false, 'summary' => '', 'message' => 'AI 测评速览尚未启用，请先在「集成扩展 → AI 测评速览」开启。'];
        }

        $apiKey = trim((string) Db::setting('ai_api_key', ''));
        if ($apiKey === '') {
            return ['ok' => false, 'summary' => '', 'message' => '尚未配置 AI API Key。'];
        }

        if ($cid > 0 && ($title === '' || $content === '')) {
            $row = Db::db()->fetchRow(
                Db::db()->select('cid', 'title', 'text')
                    ->from('table.contents')
                    ->where('cid = ?', $cid)
                    ->limit(1)
            );
            if (!$row) {
                return ['ok' => false, 'summary' => '', 'message' => '未找到指定文章（CID #' . $cid . '）。'];
            }
            if ($title === '') {
                $title = (string) ($row['title'] ?? '');
            }
            if ($content === '') {
                $content = (string) ($row['text'] ?? '');
            }
        }

        $plain = self::extractCleanText($content);
        if (mb_strlen($plain, 'UTF-8') < 20) {
            return ['ok' => false, 'summary' => '', 'message' => '文章有效正文过短（少于 20 字），无法提炼摘要。'];
        }

        $provider = strtolower(trim((string) Db::setting('ai_provider', 'deepseek')));
        $apiBase = trim((string) Db::setting('ai_api_base', ''));
        if ($apiBase === '') {
            $apiBase = $provider === 'openai' ? 'https://api.openai.com/v1' : 'https://api.deepseek.com/v1';
        }
        if (!preg_match('#^https?://#i', $apiBase)) {
            return ['ok' => false, 'summary' => '', 'message' => 'AI API Base URL 格式无效。'];
        }

        $endpoint = rtrim($apiBase, '/');
        if (substr($endpoint, -17) !== '/chat/completions') {
            $endpoint .= '/chat/completions';
        }

        $model = trim((string) Db::setting('ai_model', ''));
        if ($model === '') {
            $model = $provider === 'openai' ? 'gpt-4o-mini' : 'deepseek-chat';
        }

        $systemPrompt = trim((string) Db::setting('ai_prompt', ''));
        if ($systemPrompt === '') {
            $systemPrompt = '请用中文提炼这篇 VPS/技术测评文章的核心要点，输出 100~150 字结构化测评结论，突出配置、优缺点与适用场景，不要使用 Markdown 标题。';
        }

        $userPrompt = "文章标题：" . ($title !== '' ? $title : '未命名文章') . "\n\n文章正文：\n" . $plain;

        $payload = json_encode([
            'model'       => $model,
            'messages'    => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => 0.4,
            'max_tokens'  => 400,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $resp = self::httpPost($endpoint, (string) $payload, [
            'Content-Type: application/json; charset=utf-8',
            'Authorization: Bearer ' . $apiKey,
        ], 25);

        if (!$resp['ok']) {
            return ['ok' => false, 'summary' => '', 'message' => '请求 AI 接口失败：' . $resp['error']];
        }

        $decoded = json_decode((string) $resp['body'], true);
        if ((int) $resp['status'] < 200 || (int) $resp['status'] >= 300) {
            $errMsg = is_array($decoded) && isset($decoded['error']['message'])
                ? (string) $decoded['error']['message']
                : ('HTTP ' . (int) $resp['status']);
            return ['ok' => false, 'summary' => '', 'message' => 'AI 接口返回错误：' . $errMsg];
        }

        $summary = '';
        if (is_array($decoded) && isset($decoded['choices'][0]['message']['content'])) {
            $summary = trim((string) $decoded['choices'][0]['message']['content']);
        }

        // 清理可能出现的多余代码块围栏或标题井号
        $summary = (string) preg_replace('/^```[a-zA-Z]*\s*|\s*```$/u', '', $summary);
        $summary = (string) preg_replace('/^#+\s*/mu', '', $summary);
        $summary = trim((string) preg_replace("/\n{3,}/", "\n\n", $summary));

        if ($summary === '') {
            return ['ok' => false, 'summary' => '', 'message' => 'AI 返回内容为空，请检查模型名称与接口响应格式。'];
        }

        if ($cid > 0) {
            self::savePostSummary($cid, $summary);
        }

        Db::log('ai.generate', $cid > 0 ? ('cid:' . $cid) : 'draft', '模型 ' . $model . ' 生成 ' . mb_strlen($summary, 'UTF-8') . ' 字');

        return [
            'ok'      => true,
            'summary' => $summary,
            'message' => $cid > 0 ? 'AI 测评速览已生成并写入文章字段。' : 'AI 测评速览已生成。',
        ];
    }

    /**
     * 读取文章已有 ai_summary 字段
     */
    public static function getPostSummary(int $cid): string
    {
        if ($cid <= 0) {
            return '';
        }
        try {
            $row = Db::db()->fetchRow(
                Db::db()->select('str_value')
                    ->from('table.fields')
                    ->where('cid = ?', $cid)
                    ->where('name = ?', 'ai_summary')
                    ->limit(1)
            );
            return $row ? trim((string) ($row['str_value'] ?? '')) : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * 将摘要写入 table.fields (name='ai_summary')
     */
    public static function savePostSummary(int $cid, string $summary): void
    {
        if ($cid <= 0) {
            return;
        }
        $db = Db::db();
        $exists = $db->fetchRow(
            $db->select('cid')->from('table.fields')
                ->where('cid = ?', $cid)
                ->where('name = ?', 'ai_summary')
                ->limit(1)
        );

        if ($exists) {
            $db->query(
                $db->update('table.fields')->rows([
                    'type'        => 'str',
                    'str_value'   => $summary,
                    'int_value'   => 0,
                    'float_value' => 0,
                ])->where('cid = ?', $cid)->where('name = ?', 'ai_summary')
            );
        } else {
            $db->query(
                $db->insert('table.fields')->rows([
                    'cid'         => $cid,
                    'name'        => 'ai_summary',
                    'type'        => 'str',
                    'str_value'   => $summary,
                    'int_value'   => 0,
                    'float_value' => 0,
                ])
            );
        }
    }

    /**
     * 剥离隐藏短代码、HTML 与超长日志块，提取核心正文
     */
    private static function extractCleanText(string $raw): string
    {
        $text = str_replace('<!--markdown-->', '', $raw);

        // 严禁把登录可见/评论可见私密内容发送给外部 AI 接口
        $text = (string) preg_replace('/\[ri-(?:login|reply)-hide\b[^\]]*\][\s\S]*?\[\/ri-(?:login|reply)-hide\]/i', '', $text);

        // 剥离其他短代码标签（保留短代码间文字）
        $text = (string) preg_replace('/\[\/?(?:ri|wi)-[a-z0-9_\-]+(?:\s+[^\]]*)?\/?\]/i', ' ', $text);

        // 压缩超长代码块（如跑分日志）
        $text = (string) preg_replace_callback('/```[\s\S]*?```/', static function ($m) {
            $block = (string) $m[0];
            if (mb_strlen($block, 'UTF-8') > 400) {
                return mb_substr($block, 0, 360, 'UTF-8') . '...';
            }
            return $block;
        }, $text);

        // 移除 Markdown 图片与 HTML 标签
        $text = (string) preg_replace('/!\[[^\]]*\]\([^)]+\)/', '', $text);
        $text = (string) preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = trim((string) preg_replace('/[ \t]+/', ' ', $text));
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", $text));

        if (mb_strlen($text, 'UTF-8') > 4000) {
            $text = mb_substr($text, 0, 4000, 'UTF-8');
        }
        return $text;
    }

    private static function httpPost(string $url, string $body, array $headers, int $timeout = 25): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'cURL 初始化失败'];
            }
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $res = curl_exec($ch);
            $err = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($res === false) {
                return ['ok' => false, 'status' => 0, 'body' => '', 'error' => $err !== '' ? $err : '请求超时'];
            }
            return ['ok' => true, 'status' => $status, 'body' => (string) $res, 'error' => ''];
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => implode("\r\n", $headers) . "\r\n",
                'content'       => $body,
                'timeout'       => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        $status = 0;
        if (isset($http_response_header) && is_array($http_response_header) && isset($http_response_header[0])) {
            if (preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                $status = (int) $m[1];
            }
        }
        if ($res === false) {
            return ['ok' => false, 'status' => $status, 'body' => '', 'error' => 'HTTP 请求失败'];
        }
        return ['ok' => true, 'status' => $status ?: 200, 'body' => (string) $res, 'error' => ''];
    }
}
