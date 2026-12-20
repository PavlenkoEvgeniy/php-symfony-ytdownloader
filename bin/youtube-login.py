#!/usr/bin/env python3
"""Sign in to YouTube through headless Chromium and save Netscape cookies.

The Admin Panel starts this script in the background. It drives Chromium over
the Chrome DevTools Protocol, publishes progress in a JSON status file, reads
verification codes from a control file, and writes account cookies only after
YouTube reports the session as authenticated.
"""

import base64
import json
import os
import re
import socket
import struct
import subprocess
import sys
import tempfile
import time
import urllib.request


class WebSocket:
    def __init__(self, host, port, path):
        self.sock = socket.create_connection((host, port), timeout=30)
        key = base64.b64encode(os.urandom(16)).decode()
        request = (
            f'GET {path} HTTP/1.1\r\n'
            f'Host: {host}:{port}\r\n'
            'Upgrade: websocket\r\n'
            'Connection: Upgrade\r\n'
            f'Sec-WebSocket-Key: {key}\r\n'
            'Sec-WebSocket-Version: 13\r\n\r\n'
        )
        self.sock.sendall(request.encode())
        buffer = b''
        while b'\r\n\r\n' not in buffer:
            data = self.sock.recv(4096)
            if not data:
                raise RuntimeError('WebSocket handshake failed: EOF')
            buffer += data
        head, self.buffer = buffer.split(b'\r\n\r\n', 1)
        if b'101' not in head.split(b'\r\n', 1)[0]:
            raise RuntimeError('WebSocket handshake failed: ' + head.decode(errors='replace'))

    def send(self, text):
        payload = text.encode()
        mask = os.urandom(4)
        header = bytearray([0x81])
        length = len(payload)
        if length < 126:
            header.append(0x80 | length)
        elif length < 65536:
            header.append(0x80 | 126)
            header += struct.pack('>H', length)
        else:
            header.append(0x80 | 127)
            header += struct.pack('>Q', length)
        header += mask
        masked = bytes(byte ^ mask[index % 4] for index, byte in enumerate(payload))
        self.sock.sendall(bytes(header) + masked)

    def _read_exact(self, length):
        while len(self.buffer) < length:
            data = self.sock.recv(65536)
            if not data:
                raise RuntimeError('WebSocket closed')
            self.buffer += data
        out, self.buffer = self.buffer[:length], self.buffer[length:]
        return out

    def recv(self):
        fragments = b''
        while True:
            first, second = self._read_exact(2)
            fin = first & 0x80
            opcode = first & 0x0F
            masked = second & 0x80
            length = second & 0x7F
            if length == 126:
                length = struct.unpack('>H', self._read_exact(2))[0]
            elif length == 127:
                length = struct.unpack('>Q', self._read_exact(8))[0]
            mask = self._read_exact(4) if masked else None
            payload = self._read_exact(length)
            if mask:
                payload = bytes(byte ^ mask[index % 4] for index, byte in enumerate(payload))
            if opcode == 0x9:
                self.sock.sendall(bytes([0x8A, 0x80]) + os.urandom(4))
                continue
            if opcode == 0x8:
                raise RuntimeError('WebSocket closed')
            fragments += payload
            if fin:
                return fragments.decode(errors='replace')


class Cdp:
    def __init__(self, websocket):
        self.websocket = websocket
        self.next_id = 1

    def send(self, method, params=None, session_id=None):
        message = {'id': self.next_id, 'method': method, 'params': params or {}}
        if session_id:
            message['sessionId'] = session_id
        self.next_id += 1
        self.websocket.send(json.dumps(message))
        while True:
            response = json.loads(self.websocket.recv())
            if response.get('id') == message['id']:
                if 'error' in response:
                    raise RuntimeError(f'{method}: {response["error"]}')
                return response.get('result', {})


class Login:
    def __init__(self):
        self.username = os.environ.get('YTDLP_USERNAME', '').strip()
        self.password = os.environ.get('YTDLP_PASSWORD', '').strip()
        self.cookies_file = os.environ.get('YT_COOKIES_FILE', '/application/var/youtube-cookies.txt')
        self.status_file = os.environ.get('YT_STATUS_FILE', '/application/var/youtube-login/status.json')
        self.state_dir = os.path.dirname(self.status_file)
        self.proxy = os.environ.get('YOUTUBE_LOGIN_PROXY', '').strip()
        self.last_status = None
        self.last_challenge = None

    def write_status(self, state, message='', challenge_number=None):
        payload = {
            'state': state,
            'message': message,
            'challenge_number': challenge_number,
            'pid': os.getpid(),
            'updated_at': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime()),
        }
        signature = (state, message, challenge_number)
        if signature == self.last_status:
            return
        self.last_status = signature
        os.makedirs(self.state_dir, exist_ok=True)
        temporary = self.status_file + '.tmp'
        with open(temporary, 'w', encoding='utf-8') as handle:
            json.dump(payload, handle)
        os.chmod(temporary, 0o600)
        os.replace(temporary, self.status_file)

    def run(self):
        if not self.username or not self.password:
            self.write_status('error', 'YouTube account credentials are not configured.')
            return 1

        profile = tempfile.mkdtemp(prefix='youtube-login-profile-')
        port = self._free_port()
        arguments = [
            '/usr/bin/chromium',
            '--headless=new',
            '--no-sandbox',
            '--disable-gpu',
            '--disable-dev-shm-usage',
            f'--remote-debugging-port={port}',
            '--remote-debugging-address=127.0.0.1',
            '--user-data-dir=' + profile,
            '--password-store=basic',
            '--disable-blink-features=AutomationControlled',
            '--user-agent=Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 '
            '(KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36',
            '--window-size=1280,900',
            'about:blank',
        ]
        if self.proxy:
            arguments.insert(-1, '--proxy-server=' + self.proxy)

        process = subprocess.Popen(arguments, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
        success = False
        try:
            self.write_status('starting', 'Starting YouTube sign-in...')
            websocket = self._connect(port)
            cdp = Cdp(websocket)
            target = cdp.send('Target.createTarget', {'url': 'about:blank'})
            session_id = cdp.send('Target.attachToTarget', {
                'targetId': target['targetId'],
                'flatten': True,
            })['sessionId']
            cdp.send('Page.enable', session_id=session_id)
            cdp.send('Runtime.enable', session_id=session_id)
            cdp.send('Network.enable', session_id=session_id)

            cdp.send('Page.navigate', {
                'url': 'https://accounts.google.com/ServiceLogin'
                '?service=youtube&continue=https%3A%2F%2Fwww.youtube.com%2F&hl=en',
            }, session_id=session_id)
            time.sleep(5)
            self.write_status('password', 'Entering the account credentials...')

            if not self._submit_email(cdp, session_id):
                self.write_status('error', 'Google rejected the sign-in for this browser.')
                return 1

            if not self._submit_password(cdp, session_id):
                self.write_status('error', 'Google rejected the sign-in for this browser.')
                return 1

            cookies = self._wait_for_login(cdp, session_id)
            if cookies is None:
                self.write_status('error', 'The sign-in timed out. Try again.')
                return 1

            self._write_cookies(cookies)
            self.write_status('success', 'YouTube sign-in succeeded; cookies saved.')
            success = True
            return 0
        except Exception as exception:  # noqa: BLE001 - status file is the error channel
            self.write_status('error', f'YouTube sign-in failed: {exception}')
            return 1
        finally:
            process.terminate()
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
            if not success:
                print('YouTube sign-in did not complete.', file=sys.stderr)

    @staticmethod
    def _free_port():
        sock = socket.socket()
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
        sock.close()
        return port

    @staticmethod
    def _connect(port):
        url = None
        for _ in range(300):
            try:
                with urllib.request.urlopen(f'http://127.0.0.1:{port}/json/version', timeout=1) as response:
                    url = json.load(response)['webSocketDebuggerUrl']
                    break
            except Exception:  # noqa: BLE001 - Chromium needs time to start
                time.sleep(0.1)
        if url is None:
            raise RuntimeError('Chromium did not open the debugging port.')
        path = url.split(str(port), 1)[1]
        return WebSocket('127.0.0.1', port, path)

    def _submit_email(self, cdp, session_id):
        self._evaluate(cdp, session_id, self._fill_script('#identifierId', self.username))
        time.sleep(1)
        self._evaluate(cdp, session_id, "document.querySelector('#identifierNext')?.click();")
        deadline = time.time() + 25
        while time.time() < deadline:
            snapshot = self._snapshot(cdp, session_id)
            if snapshot.get('hasPassword'):
                time.sleep(2)
                return True
            if 'rejected' in snapshot.get('url', '') or 'Couldn' in snapshot.get('text', ''):
                return False
            time.sleep(1)
        return False

    def _submit_password(self, cdp, session_id):
        self._evaluate(cdp, session_id, self._fill_script('input[type=password]', self.password))
        time.sleep(1)
        self._evaluate(cdp, session_id, "document.querySelector('#passwordNext')?.click();")
        return True

    def _wait_for_login(self, cdp, session_id):
        deadline = time.time() + 300
        while time.time() < deadline:
            time.sleep(2)
            snapshot = self._snapshot(cdp, session_id)
            url = snapshot.get('url', '')
            text = snapshot.get('text', '')

            if 'rejected' in url or 'Couldn’t sign you in' in text or "Couldn't sign you in" in text:
                self.write_status('error', 'Google rejected the sign-in for this browser.')
                return None

            if 'google.com' in url:
                self._click_recovery_skip(cdp, session_id, url, text)
                self._click_consent(cdp, session_id, text)
                self._submit_pending_code(cdp, session_id, url, text)
                number = self._challenge_number(text)
                if number is not None:
                    if number != self.last_challenge:
                        self.last_challenge = number
                        self.write_status('challenge', self._challenge_message(text), number)
                elif 'challenge/dp' in url or 'Verify' in text or 'verification code' in text.lower():
                    self.write_status('challenge', self._challenge_message(text))
                elif 'recoveryoptions' in url or 'Make sure you can always sign in' in text:
                    self.write_status('password', 'Skipping optional recovery options...')
                elif 'challenge/pwd' in url:
                    self.write_status('password', 'Completing the sign-in...')
                continue

            if 'youtube.com' in url:
                cookies = cdp.send('Network.getAllCookies', session_id=session_id).get('cookies', [])
                self.write_status('password', 'Completing YouTube sign-in...')
                if self._authenticated(cookies):
                    cdp.send('Page.navigate', {'url': 'https://www.youtube.com/'}, session_id=session_id)
                    time.sleep(4)
                    return cdp.send('Network.getAllCookies', session_id=session_id).get('cookies', [])
                time.sleep(2)
                cookies = cdp.send('Network.getAllCookies', session_id=session_id).get('cookies', [])
                if self._authenticated(cookies):
                    return cookies
        return None

    @staticmethod
    def _authenticated(cookies):
        names = {cookie.get('name') for cookie in cookies}
        return 'LOGIN_INFO' in names and bool(
            names & {'SAPISID', '__Secure-1PAPISID', '__Secure-3PAPISID'}
        )

    def _submit_pending_code(self, cdp, session_id, url, text):
        code_path = os.path.join(self.state_dir, 'code.txt')
        if not os.path.exists(code_path):
            return
        try:
            with open(code_path, encoding='utf-8') as handle:
                code = handle.read().strip()
        finally:
            os.unlink(code_path)
        if not code or 'accounts.google.com' not in url:
            return
        script = """(() => {
            const input = Array.from(document.querySelectorAll('input'))
                .find(el => el.type !== 'hidden' && el.type !== 'submit' && !el.disabled);
            if (!input) return false;
            const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
            setter.call(input, %s);
            input.dispatchEvent(new Event('input', {bubbles: true}));
            input.dispatchEvent(new Event('change', {bubbles: true}));
            input.focus();
            const button = Array.from(document.querySelectorAll('button')).find(btn =>
                /next|verify|continue|submit/i.test((btn.innerText || '').trim()));
            if (button) {
                button.click();
                return true;
            }
            input.form?.requestSubmit();
            return true;
        })()""" % json.dumps(code)
        self._evaluate(cdp, session_id, script)
        self.write_status('challenge', 'Verification code submitted; waiting for Google...')

    def _click_recovery_skip(self, cdp, session_id, url, text):
        if 'recoveryoptions' not in url and 'Make sure you can always sign in' not in text:
            return
        for label in ('Cancel', 'Skip', 'Not now'):
            script = """(() => {
                const button = Array.from(document.querySelectorAll('button, div[role=button]'))
                    .find(el => (el.innerText || '').trim() === %s);
                if (button) { button.click(); return true; }
                return false;
            })()""" % json.dumps(label)
            if self._evaluate(cdp, session_id, script):
                time.sleep(2)
                return

    def _click_consent(self, cdp, session_id, text):
        for label in ('Accept all', 'I agree'):
            if label in text:
                script = """(() => {
                    const button = Array.from(document.querySelectorAll('button, div[role=button], a'))
                        .find(el => (el.innerText || '').trim() === %s);
                    if (button) { button.click(); return true; }
                    return false;
                })()""" % json.dumps(label)
                if self._evaluate(cdp, session_id, script):
                    time.sleep(2)
                return

    @staticmethod
    def _challenge_number(text):
        match = re.search(r'tap\s+(\d{1,2})\s+on', text, re.IGNORECASE)
        if match:
            return int(match.group(1))
        match = re.search(r'(?:choose|select)\D{0,40}?(\d{1,2})\b', text, re.IGNORECASE)
        if match:
            return int(match.group(1))
        return None

    @staticmethod
    def _challenge_message(text):
        compact = ' '.join(text.split())
        if len(compact) > 400:
            compact = compact[:400] + '...'
        return compact

    def _snapshot(self, cdp, session_id):
        script = """JSON.stringify({
            url: location.href,
            text: (document.body.innerText || '').slice(0, 2000),
            hasPassword: !!document.querySelector('input[type=password]')
        })"""
        value = self._evaluate(cdp, session_id, script)
        try:
            return json.loads(value) if value else {}
        except json.JSONDecodeError:
            return {}

    @staticmethod
    def _fill_script(selector, value):
        return """(() => {
            const input = document.querySelector(%s);
            if (!input) return false;
            const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
            setter.call(input, %s);
            input.dispatchEvent(new Event('input', {bubbles: true}));
            input.dispatchEvent(new Event('change', {bubbles: true}));
            input.focus();
            return true;
        })()""" % (json.dumps(selector), json.dumps(value))

    @staticmethod
    def _evaluate(cdp, session_id, script):
        result = cdp.send('Runtime.evaluate', {
            'expression': script,
            'returnByValue': True,
            'awaitPromise': True,
        }, session_id=session_id)
        return result.get('result', {}).get('value')

    def _write_cookies(self, cookies):
        lines = ['# Netscape HTTP Cookie File', '# Generated by youtube-login.py', '']
        for cookie in cookies:
            domain = cookie.get('domain', '')
            if not domain:
                continue
            prefix  = '#HttpOnly_' if cookie.get('httpOnly') else ''
            expires = int(cookie.get('expires', 0) or 0)
            lines.append('\t'.join([
                prefix + domain,
                'TRUE' if domain.startswith('.') else 'FALSE',
                cookie.get('path', '/'),
                'TRUE' if cookie.get('secure') else 'FALSE',
                str(max(expires, 0)),
                cookie.get('name', ''),
                cookie.get('value', ''),
            ]))
        directory = os.path.dirname(self.cookies_file)
        os.makedirs(directory, exist_ok=True)
        temporary = self.cookies_file + '.tmp'
        with open(temporary, 'w', encoding='utf-8') as handle:
            handle.write('\n'.join(lines) + '\n')
        os.chmod(temporary, 0o600)
        os.replace(temporary, self.cookies_file)


def main():
    return Login().run()


if __name__ == '__main__':
    raise SystemExit(main())
