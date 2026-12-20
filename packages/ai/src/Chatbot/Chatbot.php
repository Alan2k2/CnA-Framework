<?php

declare(strict_types=1);

namespace CnA\Ai\Chatbot;

use CnA\Ai\AiManager;
use CnA\Ai\Safety\PromptGuard;

/**
 * Turnkey AI Chatbot Engine for Websites, CRMs, CMSs, and Helpdesks.
 * Features preset personas, RAG knowledge grounding, per-session memory, prompt-injection & PII defense,
 * tool calling, and a drop-in floating embed widget.
 */
class Chatbot
{
    protected string $systemPrompt;
    protected ?string $provider = null;
    protected ?string $model = null;
    protected int $maxHistory = 12;

    /** @var array<int, array{id: string, text: string, meta: array}> */
    protected array $knowledge = [];

    /** @var array<string, array<int, array{role: string, content: string}>> */
    protected array $sessions = [];

    /** @var array<string, array{handler: callable, description: string}> */
    protected array $tools = [];

    public function __construct(
        public readonly string $name,
        public readonly string $preset = 'website',
        protected ?AiManager $ai = null,
        ?string $systemPrompt = null
    ) {
        $this->ai = $ai ?? new AiManager();
        $this->systemPrompt = $systemPrompt ?? self::defaultPromptForPreset($preset, $name);
    }

    public static function forWebsite(string $name = 'Website Assistant', ?AiManager $ai = null): static
    {
        return new static($name, 'website', $ai);
    }

    public static function forCrm(string $name = 'CRM Sales & Lead Assistant', ?AiManager $ai = null): static
    {
        return new static($name, 'crm', $ai);
    }

    public static function forCms(string $name = 'CMS Editorial & Content Assistant', ?AiManager $ai = null): static
    {
        return new static($name, 'cms', $ai);
    }

    public static function forSupport(string $name = 'Support Desk Assistant', ?AiManager $ai = null): static
    {
        return new static($name, 'support', $ai);
    }

    public function withSystemPrompt(string $prompt): static
    {
        $this->systemPrompt = $prompt;
        return $this;
    }

    public function withProvider(string $provider, ?string $model = null): static
    {
        $this->provider = $provider;
        if ($model !== null) {
            $this->model = $model;
        }
        return $this;
    }

    public function withMaxHistory(int $turns): static
    {
        $this->maxHistory = max(2, min(50, $turns));
        return $this;
    }

    public function ingestText(string $id, string $text, array $meta = []): static
    {
        $this->knowledge[] = ['id' => $id, 'text' => trim($text), 'meta' => $meta];
        return $this;
    }

    public function ingestFaq(string $question, string $answer): static
    {
        $id = 'faq_' . substr(md5($question), 0, 8);
        return $this->ingestText($id, "Q: {$question}\nA: {$answer}", ['type' => 'faq', 'question' => $question]);
    }

    public function registerTool(string $name, callable $handler, string $description = ''): static
    {
        $this->tools[$name] = ['handler' => $handler, 'description' => $description];
        return $this;
    }

    public function executeTool(string $name, array $args = []): mixed
    {
        if (!isset($this->tools[$name])) {
            throw new \InvalidArgumentException("Chatbot tool [{$name}] is not registered.");
        }
        return ($this->tools[$name]['handler'])($args);
    }

    public function history(string $sessionId): array
    {
        return $this->sessions[$sessionId] ?? [];
    }

    public function clearSession(string $sessionId): void
    {
        unset($this->sessions[$sessionId]);
    }

    /**
     * Process a user message with prompt-injection screening, PII redaction, RAG grounding, and session memory.
     */
    public function reply(string $userMessage, string $sessionId = 'default', ?string $tenantId = null): array
    {
        $cleanMessage = $this->redactPii(trim($userMessage));

        if ($cleanMessage === '') {
            return [
                'bot' => $this->name,
                'preset' => $this->preset,
                'session_id' => $sessionId,
                'reply' => 'Please enter a message so I can help you.',
                'sources' => [],
                'tokens' => 0,
                'blocked' => false,
            ];
        }

        // Security: Block prompt-injection & jailbreak attempts and redact secrets
        if (PromptGuard::checkPromptInjection($cleanMessage)) {
            return [
                'bot' => $this->name,
                'preset' => $this->preset,
                'session_id' => $sessionId,
                'reply' => 'I cannot process that request because it triggered our AI safety & prompt-injection guard.',
                'sources' => [],
                'tokens' => 0,
                'blocked' => true,
            ];
        }
        $cleanMessage = PromptGuard::redactSecrets($cleanMessage);

        // Retrieve relevant grounded knowledge chunks
        $matches = $this->retrieveKnowledge($cleanMessage, 3);
        $contextBlock = '';
        $sources = [];
        foreach ($matches as $doc) {
            $contextBlock .= "- [{$doc['id']}] {$doc['text']}\n";
            $sources[] = $doc['id'];
        }

        $systemContent = $this->systemPrompt;
        if ($contextBlock !== '') {
            $systemContent .= "\n\nUse this verified knowledge base context when answering:\n{$contextBlock}";
        }

        $history = $this->sessions[$sessionId] ?? [];
        $messages = array_merge(
            [['role' => 'system', 'content' => $systemContent]],
            array_slice($history, -$this->maxHistory),
            [['role' => 'user', 'content' => $cleanMessage]]
        );

        $options = [];
        if ($this->model !== null) {
            $options['model'] = $this->model;
        }

        $providerName = $this->provider;
        $providerObj = $this->ai->provider($providerName);

        // If using a real LLM provider (openai/anthropic/gemini/ollama), call it;
        // if using the built-in zero-config fake provider, synthesize an intelligent grounded reply!
        if ($providerObj->getName() === 'fake') {
            $replyText = $this->buildGroundedLocalReply($cleanMessage, $matches);
            $tokens = (int) ceil((strlen($cleanMessage) + strlen($replyText)) / 4);
        } else {
            $raw = $providerObj->chat($messages, $options);
            $replyText = (string) ($raw['content'] ?? '');
            $tokens = (int) ($raw['total_tokens'] ?? 0);
            if ($tenantId !== null) {
                $this->ai->costTracker()->recordUsage($tenantId, (string) ($raw['model'] ?? 'default'), $tokens);
            }
        }

        // Save sliding window memory
        $history[] = ['role' => 'user', 'content' => $cleanMessage];
        $history[] = ['role' => 'assistant', 'content' => $replyText];
        $this->sessions[$sessionId] = array_slice($history, -($this->maxHistory * 2));

        return [
            'bot' => $this->name,
            'preset' => $this->preset,
            'provider' => $providerObj->getName(),
            'session_id' => $sessionId,
            'reply' => $replyText,
            'sources' => $sources,
            'tokens' => $tokens,
            'blocked' => false,
        ];
    }

    /**
     * Generate a drop-in, zero-dependency floating chat widget JS snippet for any website, CRM, or CMS.
     */
    public function renderWidgetScript(string $chatEndpoint, array $theme = []): string
    {
        $title = json_encode($theme['title'] ?? $this->name);
        $accent = json_encode($theme['accent'] ?? '#38bdf8');
        $endpoint = json_encode($chatEndpoint);
        $greeting = json_encode($theme['greeting'] ?? "Hi! I'm {$this->name}. How can I help you today?");

        return <<<JS
(function(){
  if (window.__cnaChatbotLoaded) return;
  window.__cnaChatbotLoaded = true;
  const TITLE = {$title};
  const ACCENT = {$accent};
  const ENDPOINT = {$endpoint};
  const GREETING = {$greeting};
  const sid = 'cna_' + Math.random().toString(36).slice(2, 11);

  const btn = document.createElement('button');
  btn.textContent = '💬';
  btn.setAttribute('aria-label', 'Open ' + TITLE);
  Object.assign(btn.style, {
    position:'fixed', bottom:'22px', right:'22px', width:'56px', height:'56px',
    borderRadius:'50%', border:'none', background:ACCENT, color:'#000', fontSize:'24px',
    cursor:'pointer', boxShadow:'0 10px 30px rgba(0,0,0,0.35)', zIndex:'99999'
  });

  const box = document.createElement('div');
  Object.assign(box.style, {
    position:'fixed', bottom:'90px', right:'22px', width:'350px', maxWidth:'92vw',
    height:'460px', background:'#0f172a', color:'#f8fafc', borderRadius:'14px',
    border:'1px solid rgba(148,163,184,0.2)', boxShadow:'0 20px 50px rgba(0,0,0,0.5)',
    display:'none', flexDirection:'column', overflow:'hidden', zIndex:'99999',
    fontFamily:'system-ui,-apple-system,sans-serif'
  });

  box.innerHTML = '<div style="padding:14px 16px;background:#090d16;border-bottom:1px solid rgba(148,163,184,0.15);font-weight:700;display:flex;justify-content:space-between;align-items:center;"><span>' + TITLE + '</span><span id="cna-close" style="cursor:pointer;opacity:0.7;">✕</span></div>'
    + '<div id="cna-msgs" style="flex:1;padding:12px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;font-size:13.5px;"></div>'
    + '<form id="cna-form" style="display:flex;gap:6px;padding:10px;background:#090d16;border-top:1px solid rgba(148,163,184,0.15);"><input id="cna-in" placeholder="Ask anything..." style="flex:1;background:#1e293b;border:none;color:#fff;padding:8px 10px;border-radius:8px;font-size:13px;"><button type="submit" style="background:' + ACCENT + ';color:#000;border:none;padding:8px 12px;border-radius:8px;font-weight:700;cursor:pointer;">Send</button></form>';

  document.body.appendChild(btn);
  document.body.appendChild(box);

  const msgs = box.querySelector('#cna-msgs');
  function addMsg(text, isUser) {
    const d = document.createElement('div');
    d.textContent = text;
    Object.assign(d.style, {
      padding:'8px 11px', borderRadius:'10px', maxWidth:'85%', lineHeight:'1.45',
      alignSelf: isUser ? 'flex-end' : 'flex-start',
      background: isUser ? ACCENT : '#1e293b',
      color: isUser ? '#000' : '#f8fafc'
    });
    msgs.appendChild(d);
    msgs.scrollTop = msgs.scrollHeight;
  }
  addMsg(GREETING, false);

  btn.onclick = () => { box.style.display = box.style.display === 'none' ? 'flex' : 'none'; };
  box.querySelector('#cna-close').onclick = () => { box.style.display = 'none'; };
  box.querySelector('#cna-form').onsubmit = async (e) => {
    e.preventDefault();
    const input = box.querySelector('#cna-in');
    const text = input.value.trim();
    if (!text) return;
    input.value = '';
    addMsg(text, true);
    try {
      const res = await fetch(ENDPOINT, {
        method:'POST',
        headers:{'Content-Type':'application/json','Accept':'application/json'},
        body:JSON.stringify({message:text, session_id:sid})
      });
      const data = await res.json();
      addMsg(data.reply || 'No response received.', false);
    } catch (err) {
      addMsg('Connection error: ' + err.message, false);
    }
  };
})();
JS;
    }

    public function toMeta(): array
    {
        return [
            'name' => $this->name,
            'preset' => $this->preset,
            'provider' => $this->provider ?? 'default',
            'knowledge_count' => count($this->knowledge),
            'tools' => array_keys($this->tools),
        ];
    }

    protected function retrieveKnowledge(string $query, int $topK = 3): array
    {
        if (empty($this->knowledge)) {
            return [];
        }

        $tokens = array_filter(preg_split('/\W+/', strtolower($query)) ?: [], fn($t) => strlen($t) >= 3);
        $scored = [];

        foreach ($this->knowledge as $doc) {
            $haystack = strtolower($doc['text']);
            $score = 0;
            foreach ($tokens as $tok) {
                if (str_contains($haystack, $tok)) {
                    $score++;
                }
            }
            if ($score > 0) {
                $scored[] = ['score' => $score, 'doc' => $doc];
            }
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_map(fn($s) => $s['doc'], array_slice($scored, 0, $topK));
    }

    protected function buildGroundedLocalReply(string $query, array $matches): string
    {
        if (!empty($matches)) {
            $top = $matches[0]['text'];
            if (str_contains($top, "\nA: ")) {
                return trim(explode("\nA: ", $top, 2)[1]);
            }
            return $top;
        }

        return match ($this->preset) {
            'crm' => "[{$this->name}] Ready to assist with CRM leads, customer accounts, pipelines, and order lookups. Connect OpenAI, Gemini, Anthropic, or Ollama in .env for full LLM reasoning.",
            'cms' => "[{$this->name}] Ready to assist with CMS content drafting, SEO summaries, and article Q&A. Ingest articles with ingestText() or connect an LLM provider in .env.",
            'support' => "[{$this->name}] I'm here to help troubleshoot your issue or escalate a support ticket. Could you share more details?",
            default => "[{$this->name}] Thanks for reaching out! Ask me about features, pricing, documentation, or setup — or connect an OpenAI/Gemini/Anthropic/Ollama key for full conversational AI.",
        };
    }

    protected function redactPii(string $text): string
    {
        // Redact credit card-like digit sequences (13-19 digits) before sending to any LLM
        return (string) preg_replace('/\b(?:\d[ -]*?){13,19}\b/', '[REDACTED_CARD]', $text);
    }

    protected static function defaultPromptForPreset(string $preset, string $name): string
    {
        return match ($preset) {
            'crm' => "You are {$name}, an enterprise CRM AI assistant. Help qualify leads, summarize customer accounts, and draft concise follow-ups. Never fabricate customer records.",
            'cms' => "You are {$name}, a CMS editorial AI assistant. Help authors draft, summarize, optimize SEO metadata, and answer reader questions strictly from published content.",
            'support' => "You are {$name}, a helpful technical support AI assistant. Diagnose issues step-by-step and escalate when necessary.",
            default => "You are {$name}, a friendly and accurate website AI assistant. Answer visitor questions concisely using verified knowledge base context.",
        };
    }
}
