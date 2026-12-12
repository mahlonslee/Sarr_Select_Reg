# heic-to (outside code kept in this project)

Converts iPhone HEIC photos to JPEG in the visitor's browser, before upload
(`docs/DECISIONS.md` D45, D66). Used only by `public/assets/js/photo-upload.js`, which fetches
it when someone chooses a HEIC file.

| | |
|---|---|
| Library | heic-to, version 1.6.7 (a browser build of the libheif decoder) |
| File | `heic-to.js`: the library's "csp" build, 3,224,697 bytes |
| From | `https://cdn.jsdelivr.net/npm/heic-to@1.6.7/dist/csp/heic-to.js`, downloaded 2026-12-06 |
| SHA-256 | `e0a515585872c319c601c33551925c9d5fee31746caf0311291ed7e6364c592c` |
| Licence | LGPL-3.0, in `LICENSE` beside this file |

The file is used exactly as downloaded: do not edit it. The site never contacts an outside
server for it. It does its work in a background worker that it starts from a `blob:` address,
which is why `Core\Response` allows `worker-src 'self' blob:` in the Content-Security-Policy.

To update it: download the same file of a newer version, replace `heic-to.js`, update this
table, and upload a real HEIC photo on the test copy before using it on the real site.
