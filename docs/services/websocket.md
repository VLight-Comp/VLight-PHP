# WebSocket

`VLight\Application\WebSocket` is a small WebSocket server (RFC 6455) built on PHP sockets. It runs from the console and needs `ext-sockets`.

## Writing a server

Extend the class and override the event methods:

```php
<?php
// app/Chat/Chat.php
namespace App\Chat;

use VLight\Application\WebSocket;

class Chat extends WebSocket
{
    protected function onOpen(\Socket $client): void
    {
        $this->broadcast('A user joined.');
    }

    protected function onMessage(\Socket $client, string $message): void
    {
        $this->broadcast($message, $client);     // everyone but the sender
        $this->send($client, "You: {$message}");
    }

    protected function onClose(\Socket $client): void
    {
        $this->broadcast('A user left.');
    }
}
```

| Member | Description |
|--------|-------------|
| `onOpen(\Socket $client)` | A client connected (after the handshake). |
| `onMessage(\Socket $client, string $message)` | A text message arrived. |
| `onClose(\Socket $client)` | A client disconnected. |
| `send(\Socket $client, string $message): bool` | Send to one client. |
| `broadcast(string $message, ?\Socket $except = null)` | Send to every client, optionally skipping one. |
| `$this->clients` | The connected client sockets. |

## Running it

Register a command for it in `app/Router/command/command.php` (the project already has one):

```php
$cli->register('websocket:server', function () {
    $options = getopt('', ['host:', 'port:']);
    (new \App\Chat\Chat($options['host'] ?? '0.0.0.0', (int) ($options['port'] ?? 9501)))->start();
});
$cli->registerAlias('ws:server', 'websocket:server');
```

```bash
php vli ws:server              # 0.0.0.0:9501
php vli ws:server --port=9000
```

The server runs until you stop it (Ctrl+C).

## Connecting from the browser

```js
const ws = new WebSocket('ws://localhost:9501');
ws.onmessage = (e) => console.log(e.data);
ws.onopen = () => ws.send('Hello!');
```

A complete chat page is in `resource/view/ws/chat.php`, served at `/ws/chat`.

!!! note
    The server speaks plain `ws://`. For `wss://` in production, put it behind a reverse proxy (for example Nginx) that handles TLS.
