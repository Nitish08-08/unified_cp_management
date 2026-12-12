import requests
from django.conf import settings

GROQ_API_URL = 'https://api.groq.com/openai/v1/chat/completions'

AVAILABLE_MODELS = [
    {'id': 'qwen/qwen3.8-27b', 'name': 'Qwen 3.8 27B (Recommended)', 'provider': 'Alibaba Cloud via Groq'},
    {'id': 'llama-3.3-70b-versatile', 'name': 'Llama 3.3 70B Versatile', 'provider': 'Meta via Groq'},
    {'id': 'llama-3.1-8b-instant', 'name': 'Llama 3.1 8B Instant', 'provider': 'Meta via Groq'},
    {'id': 'mixtral-8x7b-32768', 'name': 'Mixtral 8x7B', 'provider': 'Mistral via Groq'},
]


def call_groq_chat(messages, model=None, api_key=None, temperature=0.4, max_tokens=2048):
    key = (api_key or settings.GROQ_API_KEY or '').strip()
    if not key:
        return {
            'ok': False,
            'error': 'Groq API key is not configured. Add GROQ_API_KEY in .env or pass your personal key in the AI Model & Key modal.',
        }

    chosen_model = (model or settings.GROQ_MODEL or 'qwen/qwen3.8-27b').strip()

    try:
        resp = requests.post(
            GROQ_API_URL,
            headers={
                'Authorization': f'Bearer {key}',
                'Content-Type': 'application/json',
            },
            json={
                'model': chosen_model,
                'messages': messages,
                'temperature': temperature,
                'max_tokens': max_tokens,
            },
            timeout=45,
        )
        data = resp.json()
        if resp.status_code != 200:
            err_msg = data.get('error', {}).get('message', f'Groq API error (HTTP {resp.status_code})')
            return {'ok': False, 'error': err_msg}

        content = data['choices'][0]['message']['content']
        return {
            'ok': True,
            'content': content,
            'model': chosen_model,
            'usage': data.get('usage', {}),
        }
    except requests.RequestException as exc:
        return {'ok': False, 'error': f'Network error contacting Groq API: {exc}'}
