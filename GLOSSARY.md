# Chat

A self-hosted, browser-only text chat system in the spirit of Discord. Each installation is one closed community.

## Instance

**Instance**:
One self-hosted installation of the chat system, which is also exactly one community. Instances are isolated from each other: there is no federation.
_Avoid_: Server, guild, community, workspace

**Admin Panel**:
The single place where an Instance is configured and administered.
_Avoid_: Backend, dashboard, settings page

**Setting**:
A behavioural option of an Instance that is changed in the Admin Panel, never in a file.
_Avoid_: Config, option, preference

**Setup**:
The one-time, in-browser step on a fresh Instance that names it and creates the Owner; it can never be run again.
_Avoid_: Installer, onboarding, wizard

## People

**Member**:
A person with an account on the Instance.
_Avoid_: User, account, participant

**Username**:
A Member's unique, lowercase name, used to Mention them.
_Avoid_: Handle, nickname, login

**Display Name**:
The free-text, non-unique name shown next to a Member's Messages.
_Avoid_: Nickname, full name

**Administrator**:
A Member whose Roles grant access to the Admin Panel.
_Avoid_: Admin user, superuser, staff

**Owner**:
The single Member who always holds every Permission, cannot be banned or demoted, and can only hand ownership to another Member.
_Avoid_: Root, super admin, creator

**Deleted Member**:
The anonymous author shown on Messages whose Member deleted their account but chose to keep their Messages.
_Avoid_: Ghost, unknown user

## Joining

**Join Policy**:
The Setting that decides how someone becomes a Member: Open, Invite-only or Approval.
_Avoid_: Registration mode, signup setting

**Invite**:
A link that lets its holder create an account, optionally limited in lifetime and number of uses.
_Avoid_: Invitation code, referral

**Join Request**:
An application for an account that waits for approval under the Approval Join Policy.
_Avoid_: Signup request, application

## Access

**Role**:
A named, ranked set of Permissions assigned to Members; a Member may only act on Members whose highest Role ranks below their own.
_Avoid_: Group, title

**Everyone**:
The baseline Role every Member implicitly holds; it cannot be deleted or removed.
_Avoid_: Default role, @everyone, base role

**Permission**:
A single capability, such as posting messages or deleting others' messages, granted through Roles.
_Avoid_: Right, privilege, ability

**Channel Override**:
An allow or deny of specific Permissions for a Role within one Channel.
_Avoid_: Channel permission, ACL

## Conversations

**Channel**:
A named, persistent text conversation that belongs to the Instance; who can see it is decided by Roles and Channel Overrides.
_Avoid_: Room, chat, private channel

**Category**:
A named group of Channels in the sidebar.
_Avoid_: Folder, section

**Direct Conversation**:
A private conversation outside any Channel, between two Members or a small group of at most ten. When everyone else has left, it stays as a read-only archive for the last participant until they leave too.
_Avoid_: DM channel, private chat, group chat

**Message**:
One post in a Channel or Direct Conversation.
_Avoid_: Post, chat line

**Reply**:
A Message that references an earlier Message in the same conversation.
_Avoid_: Quote, thread

**Mention**:
A reference inside a Message to a Member or Role that notifies them.
_Avoid_: Ping, tag

**Reaction**:
An emoji, either a Unicode one or a Custom Emoji, attached to a Message by a Member.
_Avoid_: Like, emote

**Custom Emoji**:
An image with a unique name that an Administrator adds to the Instance, for every Member to use in Messages and Reactions.
_Avoid_: Emote, sticker, smiley

**Attachment**:
A file uploaded as part of a Message.
_Avoid_: Upload, file, media

## Moderation

**Ban**:
A permanent lock of a Member's account that also invalidates their Invites.
_Avoid_: Kick, suspension

**Timeout**:
A temporary state in which a Member can read but cannot post, edit or react.
_Avoid_: Mute, suspension

**Block**:
A Member's personal choice to stop another Member from starting Direct Conversations with them and to hide that Member's Messages, in conversations, search results and Mention notifications.
_Avoid_: Ignore, mute

**Moderation Log**:
The record of every moderation action, who took it and against whom, without the moderated content.
_Avoid_: Audit log, history
