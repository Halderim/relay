"""Seam 3: change Messages over HTTP and receive each change through a WebSocket via nginx to Reverb.

Usage: smoke_live_message.py BASE_URL EMAIL PASSWORD

Needs the `websockets` package. Logs in as the given Member (the Owner, after
Setup), creates a Category and a Channel, subscribes to the Channel's private
broadcast channel the way Echo does, then posts a Reply, edits it, reacts to it,
takes the Reaction back and deletes it, waiting for each broadcast to arrive.
Then it uploads an image, waits for the queue's thumbnail and fetches both
through their signed URLs. Finally a second Member joins through an Invite and Mentions the Owner, who
must get the unread update and the Mention on their own broadcast channel.
Both join the Instance-wide presence channel: the Owner sees the other's typing,
and the other receives the Owner's idle whisper with the user id Reverb adds.
A Member who loses view of the Channel is told and receives none of its Messages.
A Ban ends the Banned Member's session in Redis at once.
"""

import html
import http.cookiejar
import json
import re
import struct
import sys
import time
import uuid
import zlib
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


def png(width: int, height: int) -> bytes:
    """A plain red PNG, built without image libraries."""

    def chunk(kind: bytes, data: bytes) -> bytes:
        return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data))

    rows = b"".join(b"\x00" + b"\xc8\x32\x32" * width for _ in range(height))
    header = struct.pack(">IIBBBBB", width, height, 8, 2, 0, 0, 0)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", header) + chunk(b"IDAT", zlib.compress(rows)) + chunk(b"IEND", b"")


def upload(path: str, fields: dict, name: str, content: bytes, content_type: str, field: str = "files[]"):
    """A multipart POST with one file, under files[] as the composer sends it unless field says otherwise."""
    boundary = uuid.uuid4().hex
    parts = [
        f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
        for key, value in fields.items()
    ]
    parts.append(
        f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"; filename="{name}"\r\n'
        f"Content-Type: {content_type}\r\n\r\n".encode() + content + b"\r\n"
    )
    data = b"".join(parts) + f"--{boundary}--\r\n".encode()
    headers = {
        "Accept": "text/html",
        "Content-Type": f"multipart/form-data; boundary={boundary}",
        "X-XSRF-TOKEN": xsrf(),
    }
    req = urllib.request.Request(BASE + path, data=data, headers=headers, method="POST")
    try:
        with opener.open(req, timeout=30) as response:
            return response.status, response.headers, b""
    except urllib.error.HTTPError as error:
        return error.code, error.headers, error.read()


def fetch(url: str, with_session: bool = True):
    """GET a URL (relative to BASE or absolute) as bytes, signed in or not."""
    url = urllib.parse.urljoin(BASE + "/", url)
    client = opener if with_session else urllib.request.build_opener(KeepRedirects)
    try:
        with client.open(urllib.request.Request(url), timeout=15) as response:
            return response.status, response.headers, response.read()
    except urllib.error.HTTPError as error:
        return error.code, error.headers, error.read()


def expect_redirect(result, to: str | None = None) -> str:
    status, headers, _ = result
    location = headers.get("Location", "")
    assert status == 302, f"expected a redirect, got {status}"
    # Laravel writes a redirect to the home page "/" as the bare base URL.
    expected = None if to is None else BASE + ("" if to == "/" else to)
    assert expected is None or location == expected, f"expected a redirect to {to}, got {location}"
    return location


def inertia_page(body: str) -> dict:
    match = re.search(r"<script[^>]*data-page[^>]*>(.*?)</script>", body, re.S) or re.search(
        r'data-page="([^"]*)"', body
    )
    assert match, "no Inertia page in the response"
    return json.loads(html.unescape(match.group(1)))


def subscribe(socket, socket_id: str, channel_name: str, as_=None) -> dict:
    status, _, body = request(
        "POST", "/broadcasting/auth", payload={"socket_id": socket_id, "channel_name": channel_name}, as_=as_
    )
    assert status == 200, f"authorising {channel_name} returned {status}: {body}"
    # Presence channels also carry the Member's channel_data.
    socket.send(json.dumps({"event": "pusher:subscribe", "data": {"channel": channel_name, **json.loads(body)}}))
    return receive(socket, "pusher_internal:subscription_succeeded")


def receive(socket, wanted: str, timeout: float = 15, frame_only: bool = False) -> dict:
    deadline = time.monotonic() + timeout

    while True:
        remaining = deadline - time.monotonic()
        assert remaining > 0, f"timed out waiting for {wanted}"
        frame = json.loads(socket.recv(timeout=remaining))
        print("ws <", frame.get("event"), flush=True)

        if frame.get("event") == "pusher:error":
            raise AssertionError(f"Reverb error: {frame.get('data')}")

        if frame.get("event") == wanted:
            if frame_only:
                return frame
            data = frame.get("data")
            return json.loads(data) if isinstance(data, str) else data


# Log in.
request("GET", "/login")
expect_redirect(request("POST", "/login", form={"email": EMAIL, "password": PASSWORD}), "/")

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

    # An image Attachment: stored, thumbnailed by the queue, served signed.
    image = png(1200, 600)
    expect_redirect(
        upload(f"/channels/{channel_id}/messages", {"body": "a picture"}, "smoke.png", image, "image/png"),
        f"/channels/{channel_id}",
    )
    attachment = receive(socket, "message.posted")["message"]["attachments"][0]
    assert attachment["is_image"] and attachment["width"] == 1200, f"received {attachment!r}"
    status, headers, body = fetch(attachment["url"])
    assert status == 200 and body == image, f"the signed URL returned {status}"
    assert headers["Content-Type"] == "image/png", f"served as {headers['Content-Type']}"
    status, _, _ = fetch(attachment["url"], with_session=False)
    assert status == 302, f"a guest got {status} for the signed URL"

    thumbnailed = receive(socket, "message.edited", timeout=30)["message"]["attachments"][0]
    status, headers, body = fetch(thumbnailed["thumbnail_url"])
    assert status == 200 and headers["Content-Type"] == "image/webp", f"thumbnail: {status} {headers['Content-Type']}"
    print(f"thumbnail: {len(body)} bytes instead of {len(image)}")

    # An avatar: cropped, stored as WebP, shown with the author's Messages.
    expect_redirect(upload("/settings/avatar", {}, "me.png", png(600, 400), "image/png", field="avatar"), "/settings/profile")
    expect_redirect(request("POST", f"/channels/{channel_id}/messages", form={"body": "with a face"}), f"/channels/{channel_id}")
    avatar_url = receive(socket, "message.posted")["message"]["author"]["avatar"]
    status, headers, body = fetch(avatar_url)
    assert status == 200 and headers["Content-Type"] == "image/webp", f"avatar: {status} {headers['Content-Type']}"
    print(f"avatar: {len(body)} bytes")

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
        "/",
    )

    subscribe(socket, socket_id, f"private-members.{owner_id}")
    expect_redirect(
        request("POST", f"/channels/{channel_id}/messages", form={"body": f"hi @{owner_username}"}, as_=other),
        f"/channels/{channel_id}",
    )
    activity = receive(socket, "unread.updated")
    assert (activity["type"], activity["id"]) == ("channel", channel_id), f"unread update for {activity!r}"
    mention = receive(socket, "mention.received")
    assert (mention["type"], mention["id"]) == ("channel", channel_id), f"received {mention!r}"
    assert mention["author"] == "Second", f"received {mention!r}"

    # Presence: both join; the other sees the Owner arrive and their idle whisper.
    with connect(f"{ws_base}/app/{key}?protocol=7&client=smoke&version=1.0&flash=false", open_timeout=15) as other_socket:
        other_socket_id = receive(other_socket, "pusher:connection_established")["socket_id"]
        here = subscribe(other_socket, other_socket_id, "presence-instance", as_=other)
        assert len(here["presence"]["ids"]) == 1, f"presence before the Owner joined: {here!r}"

        subscribe(socket, socket_id, "presence-instance")
        added = receive(other_socket, "pusher_internal:member_added")
        assert str(added["user_id"]) == str(owner_id), f"member_added {added!r}"

        socket.send(json.dumps({"event": "client-status", "channel": "presence-instance", "data": {"status": "idle"}}))
        whisper = receive(other_socket, "client-status", frame_only=True)
        assert str(whisper.get("user_id")) == str(owner_id), f"the whisper carries {whisper!r}"
        assert whisper["data"] == {"status": "idle"}, f"whispered {whisper!r}"

        # Typing, sent by the server under the other's authenticated name.
        status, _, _ = request("POST", f"/channels/{channel_id}/typing", payload={}, as_=other)
        assert status == 204, f"typing returned {status}"
        typing = receive(socket, "typing")
        assert typing["member"]["display_name"] == "Second", f"typing {typing!r}"

    # A Direct Conversation: the other starts one, the Owner is told, subscribes to
    # its private channel and gets the Message live, with an excerpt for the notification.
    location = expect_redirect(request("POST", "/direct", form={"member_ids[]": owner_id}, as_=other))
    direct_id = int(location.rstrip("/").rsplit("/", 1)[1])
    joined = receive(socket, "direct.joined")
    assert joined["id"] == direct_id, f"direct.joined {joined!r}"
    subscribe(socket, socket_id, f"private-direct.{direct_id}")
    expect_redirect(
        request("POST", f"/direct/{direct_id}/messages", form={"body": "just us"}, as_=other),
        f"/direct/{direct_id}",
    )
    posted = receive(socket, "message.posted")
    assert posted["message"]["body"] == "just us", f"direct message {posted!r}"
    activity = receive(socket, "unread.updated")
    assert (activity["type"], activity["id"], activity["excerpt"]) == ("direct", direct_id, "just us"), f"{activity!r}"
    status, _, _ = request("GET", f"/direct/{direct_id}")
    assert status == 200, f"opening the Direct Conversation returned {status}"

    # Search on MariaDB FULLTEXT: prefixes match, every word must occur (stopwords
    # such as "with" don't get in the way), and a Direct Conversation's Messages
    # are found by its participants.
    def found(query: str, as_=None) -> list[str]:
        status, _, body = request("GET", "/search?" + urllib.parse.urlencode({"q": query}), as_=as_)
        assert status == 200, f"search returned {status}"
        return [item["excerpt"] for item in inertia_page(body)["props"]["results"]["items"]]

    assert found("pictu") == ["a picture"], f"prefix search: {found('pictu')!r}"
    assert found("with face") == ["with a face"], f"stopword and word: {found('with face')!r}"
    assert found("face picture") == [], "a missing word finds nothing"
    assert found("just") == ["just us"], f"direct message search: {found('just')!r}"

    # Export: built by the queue worker, offered through a signed link.
    expect_redirect(request("POST", "/settings/export", as_=other))
    for _ in range(30):
        status, _, body = request("GET", "/settings/profile", as_=other)
        export = inertia_page(body)["props"]["dataExport"]
        if export["status"] != "pending":
            break
        time.sleep(1)
    assert export["status"] == "ready", f"export {export!r}"
    status, _, body = request("GET", export["url"], as_=other)
    data = json.loads(body)
    assert status == 200 and data["profile"]["username"] == "smoke_second", f"export {status} {data.get('profile')!r}"
    assert "hi @" + owner_username in [m["body"] for m in data["messages"]], "the export holds own Messages"

    # Account deletion: a third Member leaves and keeps their Message, now by the
    # Deleted Member; the Owner can't delete their account before handing over.
    expect_redirect(request("POST", "/invites", form={"max_uses": 1}))
    status, _, body = request("GET", "/invites")
    third_path = urllib.parse.urlparse(inertia_page(body)["props"]["invites"][0]["url"]).path
    third = browser()
    request("GET", third_path, as_=third)
    form = {"email": "smoke-third@example.com", "username": "smoke_third", "display_name": "Third",
            "password": PASSWORD + "-3", "password_confirmation": PASSWORD + "-3"}
    expect_redirect(request("POST", third_path, form=form, as_=third), "/")
    expect_redirect(
        request("POST", f"/channels/{channel_id}/messages", form={"body": "farewell everyone"}, as_=third),
        f"/channels/{channel_id}",
    )
    receive(socket, "message.posted")
    location = expect_redirect(request("DELETE", "/settings/profile", form={"password": PASSWORD + "-3"}, as_=third))
    assert location.rstrip("/") == BASE, f"deleting the account led to {location}"
    status, _, body = request("GET", "/search?q=farewell")
    kept = inertia_page(body)["props"]["results"]["items"]
    assert [(item["excerpt"], item["author"]) for item in kept] == [("farewell everyone", None)], f"kept {kept!r}"
    location = expect_redirect(request("DELETE", "/settings/profile", form={"password": PASSWORD}))
    status, _, body = request("GET", "/settings/profile")
    assert inertia_page(body)["props"]["isOwner"] is True, "the Owner is still there"

    # Losing access: a Channel Override takes view from Everyone. The other is told
    # on their own channel, leaves the Channel's channel the way the client does,
    # gets no further Messages from it and can't subscribe again.
    other_id = posted["message"]["author"]["id"]
    with connect(f"{ws_base}/app/{key}?protocol=7&client=smoke&version=1.0&flash=false", open_timeout=15) as other_socket:
        other_socket_id = receive(other_socket, "pusher:connection_established")["socket_id"]
        subscribe(other_socket, other_socket_id, f"private-members.{other_id}", as_=other)
        subscribe(other_socket, other_socket_id, f"private-channels.{channel_id}", as_=other)

        status, _, body = request("GET", f"/channels/{channel_id}/settings")
        assert status == 200, f"opening the Channel settings returned {status}"
        everyone_id = next(r["id"] for r in inertia_page(body)["props"]["roles"] if r["isEveryone"])
        expect_redirect(request("PUT", f"/channels/{channel_id}/overrides/{everyone_id}", form={"deny[]": "view_channel"}))

        changed = receive(other_socket, "access.changed")
        assert {"type": "channel", "id": channel_id} in changed["lost"], f"access.changed {changed!r}"
        other_socket.send(json.dumps({"event": "pusher:unsubscribe", "data": {"channel": f"private-channels.{channel_id}"}}))

        expect_redirect(
            request("POST", f"/channels/{channel_id}/messages", form={"body": "not for everyone"}),
            f"/channels/{channel_id}",
        )
        deadline = time.monotonic() + 3
        while (remaining := deadline - time.monotonic()) > 0:
            try:
                frame = json.loads(other_socket.recv(timeout=remaining))
            except TimeoutError:
                break
            assert frame.get("event") != "message.posted", f"a Member without access received {frame!r}"
        status, _, _ = request(
            "POST", "/broadcasting/auth",
            payload={"socket_id": other_socket_id, "channel_name": f"private-channels.{channel_id}"}, as_=other,
        )
        assert status == 403, f"subscribing again without access returned {status}"

        # View back: told again, with nothing lost.
        expect_redirect(request("PUT", f"/channels/{channel_id}/overrides/{everyone_id}", form={}))
        changed = receive(other_socket, "access.changed")
        assert changed["lost"] == [], f"access.changed {changed!r}"

    # Moderation: the Owner deletes the other's Message (live for everyone), then
    # puts them in Timeout (posting refused) and Bans them (logged out).
    other_id = posted["message"]["author"]["id"]
    status, _, body = request(
        "DELETE", f"/channels/{channel_id}/messages/{mention['message_id']}", payload={"reason": "smoke"}
    )
    assert status == 200, f"moderator delete returned {status}: {body}"
    deleted = receive(socket, "message.deleted")
    assert deleted["id"] == mention["message_id"], f"deleted {deleted!r}"

    until = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime(time.time() + 3600))
    expect_redirect(request("POST", f"/members/{other_id}/timeout", form={"until": until, "reason": "smoke"}))
    status, _, _ = request("POST", f"/channels/{channel_id}/messages", form={"body": "muted?"}, as_=other)
    assert status == 403, f"posting in Timeout returned {status}"

    expect_redirect(request("POST", f"/members/{other_id}/ban"))
    location = expect_redirect(request("GET", "/", as_=other))
    assert location.endswith("/login"), f"a Banned Member was sent to {location}"
    # The Ban ended the session in Redis: the request came in as a guest, so the
    # login page carries no "banned" error. Had the session survived, the
    # LogOutBannedMembers fallback would have logged them out with that error.
    status, _, body = request("GET", "/login", as_=other)
    errors = inertia_page(body)["props"].get("errors") or {}
    assert not errors, f"the Banned Member's session survived the Ban: {errors!r}"

print("Received posting, editing, Reactions, deleting, Attachments, an avatar, unread updates, a Mention, presence, typing and a Direct Message over the WebSocket, searched, exported, deleted an account, lost access, and moderated a Member.")
