# Help Videos Manager

Keep one library of training videos and decide which ones each client sees. The videos
then show up inside each client's WordPress dashboard, and stay current when you change
something here.

I built this because I record a lot of short how-to videos for the sites I look after,
and keeping every client's copy up to date by hand was not going to last. Now I add or
swap a video once and every site that should have it gets it.

This plugin is the hub: the one site where you manage everything. Each client site runs
a small companion plugin, **Help Videos**, which fetches that client's list and plays it
in wp-admin.

The hub doesn't host video files. You paste a link from Loom, YouTube, Vimeo, Bunny
Stream or WordPress.tv, and the hub works out the embed, thumbnail and length for you.

## Requirements

- WordPress 6.0 or newer
- PHP 7.4 or newer
- The hub site has to be reachable over HTTPS by your client sites. If it sits behind a
  password prompt or a "coming soon" page, the hub will warn you, because client sites
  can't get through that.

## Install

1. Download `help-video-hub.zip` from the
   [latest release](https://github.com/patric-boehner/help-video-hub/releases/latest) and
   upload it under **Plugins → Add New** on the site you want to use as your hub.
2. Activate **Help Videos Manager**.
3. Install the [Help Videos companion plugin](https://github.com/patric-boehner/help-video-hub-companion)
   on each client site.

Everything lives under a **Help Videos** menu in the hub's dashboard, with three
screens: All Videos, Collections and Clients.

## Getting started

### 1. Add your videos

Go to **Help Videos → All Videos**, add a new video and paste its link. If you leave the title
blank, the hub uses the video's own title. Add a short description if it helps, then
publish.

To change the order videos appear in, use the **Reorder** button on the All Videos
list and drag the rows (the arrow keys work too).

### 2. Group them into collections

A collection is a set of videos that belong together, such as "Getting started" or
"Online store". Create them under **Help Videos → Collections**, then add videos to a
collection from each video's edit screen.

Collections do two jobs. They decide who gets which videos, and they become the section
headings on the client's site. When you add a video to a collection, every client
subscribed to that collection gets it.

### 3. Add a client

Go to **Help Videos → Clients**, add a new client, give them a name and save. The hub
creates an access key and shows it to you once. Copy it then, because it can't be shown
again.

On the same screen you can:

- **Turn collections on** for this client. Open a collection to switch off individual
  videos that don't apply to them.
- **Add videos just for this client**, on top of their collections. This is where a
  Loom you recorded for one person goes. These appear under "Additional Videos" on
  their site.
- **Limit the key to specific sites**, by listing the domains it may be used from
  (remember staging and local copies). Leave it empty and the key works from anywhere.

### 4. Connect the client's site

On the client's site, go to **Settings → Help Videos**, paste the access key and save.
Their videos appear under the **Help Videos** menu in their dashboard.

Client sites keep a copy of their list for an hour, so a change on the hub can take up
to that long to appear. If the hub is ever unreachable, they keep showing the last list
they received.

## Access keys

Each client has their own key. The hub stores a hash of it, not the key itself, so
nobody can read keys out of the database, including you. After the first time, the
client screen only shows the last few characters so you can check the right one is in
place.

If a key is lost, or you want to cut off access, use **Regenerate** on the client
screen. The old key stops working straight away and you get a new one to copy.

## Keeping an eye on things

The Clients list shows how many videos each client sees, which collections they have,
the sites their key has connected from and when they last connected. A client that was
connected and then goes quiet is flagged under **Needs attention**. That usually means
the companion was deactivated or the key was changed.

The list of connected sites is reported by the client site itself, so treat it as a
helpful hint, not as proof.

## For developers

Client sites talk to two REST routes on the hub:

- `GET /wp-json/hvh/v1/videos` returns the videos for one client.
- `GET /wp-json/hvh/v1/status` lets a companion check that its key is still good.

Both expect the key in an `X-HVH-Key` request header. Responses to expect:

| Status | Meaning |
| --- | --- |
| 401 | The key is missing or wrong |
| 403 | The key is valid but not allowed from that site |
| 429 | Too many failed attempts from one address |

On a local install (`wp_get_environment_type()` is `local`) you can pass `?key=` in the
URL to test in a browser. That is switched off everywhere else, because keys in URLs
end up in server logs.

A few filters are available:

- `hvh_auth_fail_limit` and `hvh_auth_fail_window` change how many failed attempts are
  allowed and over what period (20 in 10 minutes by default).
- `hvh_request_ip` lets you correct the visitor address if your hub is behind a proxy.
- `hvh_max_seen_domains` changes how many connected sites are remembered per client.

The code is plain procedural PHP with no build step. Videos and clients are private
custom post types, collections are a taxonomy, and everything else is post meta, so
there are no custom database tables.

## License

GPL-2.0-or-later
