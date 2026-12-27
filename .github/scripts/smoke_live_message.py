"""Seam 3: change Messages over HTTP and receive each change through a WebSocket via nginx to Reverb.

Usage: smoke_live_message.py BASE_URL EMAIL PASSWORD

Needs the `websockets` package. Logs in as the given Member (the Owner, after
Setup), creates a Category and a Channel, subscribes to the Channel's private
broadcast channel the way Echo does, then posts a Reply, edits it, reacts to it,
takes the Reaction back and deletes it, waiting for each broadcast to arrive.
Finally a second Member joins through an Invite and Mentions the Owner, who
must get the unread update and the Mention on their own broadcast channel.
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

class KeepRedirects(urllib.request.HTTPRedirectHandler):
    """Return redirects as they are, so their Location can be checked."""

    def redirect_request(self, *args, **kwargs):
        return None


def browser():
    """A cookie jar and opener: one signed-in person."""
    jar = http.cookiejar.CookieJar()
    return jar, urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), KeepRedirects)


jar, opener = browser()


def xsrf() -> str:
    return urllib.parse.unquote(next(c.value for c in jar if c.name == "XSRF-TOKEN"))


def request(method: str, path: str, form: dict | None = None, payload: dict | None = None, as_=None):
    """A request as the Owner, or as another browser() given in as_."""
    global jar, opener
    if as_ is not None:
        saved = jar, opener
        jar, opener = as_
        try:
            return request(method, path, form, payload)
        finally:
            jar, opener = saved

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


def subscribe(socket, socket_id: str, channel_name: str) -> None:
    status, _, body = request(
        "POST", "/broadcasting/auth", payload={"socket_id": socket_id, "channel_name": channel_name}
    )
    assert status == 200, f"authorising {channel_name} returned {status}: {body}"
    socket.send(json.dumps({"event": "pusher:subscribe", "data": {"channel": channel_name, "auth": json.loads(body)["auth"]}}))
    receive(socket, "pusher_internal:subscription_succeeded")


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
props = inertia_page(body)["props"]
key = props["reverb"]["key"]
owner_id = props["auth"]["member"]["id"]
owner_username = props["auth"]["member"]["username"]

ws_base = BASE.replace("http://", "ws://", 1).replace("https://", "wss://", 1)
with connect(f"{ws_base}/app/{key}?protocol=7&client=smoke&version=1.0&flash=false", open_timeout=15) as socket:
    socket_id = receive(socket, "pusher:connection_established")["socket_id"]

    subscribe(socket, socket_id, f"private-channels.{channel_id}")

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

    # A second Member, through an Invite, Mentions the Owner.
    expect_redirect(request("POST", "/invites", form={"max_uses": 1}))
    status, _, body = request("GET", "/invites")
    invite_url = inertia_page(body)["props"]["invites"][0]["url"]
    invite_path = urllib.parse.urlparse(invite_url).path

    other = browser()
    request("GET", invite_path, as_=other)
    password = PASSWORD + "-2"
    expect_redirect(
        request(
            "POST",
            invite_path,
            form={
                "email": "smoke-second@example.com",
                "username": "smoke_second",
                "display_name": "Second",
                "password": password,
                "password_confirmation": password,
            },
            as_=other,
        ),
        "/dashboard",
    )

    subscribe(socket, socket_id, f"private-members.{owner_id}")
    expect_redirect(
        request("POST", f"/channels/{channel_id}/messages", form={"body": f"hi @{owner_username}"}, as_=other),
        f"/channels/{channel_id}",
    )
    activity = receive(socket, "unread.updated")
    assert activity["channel_id"] == channel_id, f"unread update for {activity!r}"
    mention = receive(socket, "mention.received")
    assert mention["channel_id"] == channel_id and mention["author"] == "Second", f"received {mention!r}"

print("Received posting, editing, Reactions, deleting, unread updates and a Mention over the WebSocket.")
