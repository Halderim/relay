"""Seam 3: change Messages over HTTP and receive each change through a WebSocket via nginx to Reverb.

Usage: smoke_live_message.py BASE_URL EMAIL PASSWORD

Needs the `websockets` package. Logs in as the given Member (the Owner, after
Setup), creates a Category and a Channel, subscribes to the Channel's private
broadcast channel the way Echo does, then posts a Reply, edits it, reacts to it,
takes the Reaction back and deletes it, waiting for each broadcast to arrive.
"""

import html
import http.cookiejar
import json
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

from websockets.sync.client import connect

BASE, EMAIL, PASSWORD = sys.argv[1:4]

jar = http.cookiejar.CookieJar()


class KeepRedirects(urllib.request.HTTPRedirectHandler):
    """Return redirects as they are, so their Location can be checked."""

    def redirect_request(self, *args, **kwargs):
        return None


opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), KeepRedirects)


def xsrf() -> str:
    return urllib.parse.unquote(next(c.value for c in jar if c.name == "XSRF-TOKEN"))


def request(method: str, path: str, form: dict | None = None, payload: dict | None = None):
    headers = {"Accept": "text/html"}
    data = None

    if form is not None:
        data = urllib.parse.urlencode(form).encode()
        headers["Content-Type"] = "application/x-www-form-urlencoded"
    elif payload is not None:
        data = json.dumps(payload).encode()
        headers["Content-Type"] = "application/json"
        headers["Accept"] = "application/json"

    if method != "GET":
        headers["X-XSRF-TOKEN"] = xsrf()

    req = urllib.request.Request(BASE + path, data=data, headers=headers, method=method)

    try:
        with opener.open(req, timeout=15) as response:
            return response.status, response.headers, response.read().decode()
    except urllib.error.HTTPError as error:
        return error.code, error.headers, error.read().decode()


def expect_redirect(result, to: str | None = None) -> str:
    status, headers, _ = result
    location = headers.get("Location", "")
    assert status == 302, f"expected a redirect, got {status}"
    assert to is None or location == BASE + to, f"expected a redirect to {to}, got {location}"
    return location


def inertia_page(body: str) -> dict:
    match = re.search(r"<script[^>]*data-page[^>]*>(.*?)</script>", body, re.S) or re.search(
        r'data-page="([^"]*)"', body
    )
    assert match, "no Inertia page in the response"
    return json.loads(html.unescape(match.group(1)))


def receive(socket, wanted: str, timeout: float = 15) -> dict:
    deadline = time.monotonic() + timeout

    while True:
        remaining = deadline - time.monotonic()
        assert remaining > 0, f"timed out waiting for {wanted}"
        frame = json.loads(socket.recv(timeout=remaining))
        print("ws <", frame.get("event"), flush=True)

        if frame.get("event") == "pusher:error":
            raise AssertionError(f"Reverb error: {frame.get('data')}")

        if frame.get("event") == wanted:
            data = frame.get("data")
            return json.loads(data) if isinstance(data, str) else data


# Log in.
request("GET", "/login")
expect_redirect(request("POST", "/login", form={"email": EMAIL, "password": PASSWORD}), "/dashboard")

# A Category and a Channel to talk in.
expect_redirect(request("POST", "/categories", form={"name": "Smoke"}))
location = expect_redirect(request("POST", "/channels", form={"category_id": 1, "name": "smoke"}))
channel_id = int(location.rstrip("/").rsplit("/", 1)[1])
print("channel", channel_id, flush=True)

# The client gets the Reverb key at runtime from the page.
status, _, body = request("GET", f"/channels/{channel_id}")
assert status == 200, f"opening the Channel returned {status}"
key = inertia_page(body)["props"]["reverb"]["key"]

ws_base = BASE.replace("http://", "ws://", 1).replace("https://", "wss://", 1)
with connect(f"{ws_base}/app/{key}?protocol=7&client=smoke&version=1.0&flash=false", open_timeout=15) as socket:
    socket_id = receive(socket, "pusher:connection_established")["socket_id"]

    channel_name = f"private-channels.{channel_id}"
    status, _, body = request(
        "POST", "/broadcasting/auth", payload={"socket_id": socket_id, "channel_name": channel_name}
    )
    assert status == 200, f"channel authorisation returned {status}: {body}"

    socket.send(json.dumps({"event": "pusher:subscribe", "data": {"channel": channel_name, "auth": json.loads(body)["auth"]}}))
    receive(socket, "pusher_internal:subscription_succeeded")

    text = f"smoke {time.time()}"
    expect_redirect(request("POST", f"/channels/{channel_id}/messages", form={"body": text}), f"/channels/{channel_id}")

    message = receive(socket, "message.posted")["message"]
    assert message["body"] == text, f"received {message['body']!r} instead of {text!r}"
    original_id = message["id"]

    # A Reply to it.
    expect_redirect(
        request("POST", f"/channels/{channel_id}/messages", form={"body": "reply", "reply_to_id": original_id}),
        f"/channels/{channel_id}",
    )
    reply = receive(socket, "message.posted")["message"]
    assert reply["reply_to"]["id"] == original_id, f"the Reply references {reply['reply_to']!r}"
    path = f"/channels/{channel_id}/messages/{reply['id']}"

    status, _, _ = request("PATCH", path, payload={"body": "reply, edited"})
    assert status == 200, f"editing returned {status}"
    edited = receive(socket, "message.edited")["message"]
    assert edited["body"] == "reply, edited" and edited["edited_at"], f"received {edited!r}"

    status, _, _ = request("POST", f"{path}/reactions", payload={"emoji": "👍"})
    assert status == 200, f"reacting returned {status}"
    assert receive(socket, "reaction.added")["emoji"] == "👍"

    status, _, _ = request("DELETE", f"{path}/reactions", payload={"emoji": "👍"})
    assert status == 200, f"removing the Reaction returned {status}"
    assert receive(socket, "reaction.removed")["emoji"] == "👍"

    status, _, _ = request("DELETE", path, payload={})
    assert status == 200, f"deleting returned {status}"
    assert receive(socket, "message.deleted")["id"] == reply["id"]

print("Received posting, editing, Reactions and deleting over the WebSocket.")
