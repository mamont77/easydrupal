"""Load the Drupal Eval Commons schemas from a pinned ai_eval release.

The canonical schemas live in ai_eval (project/ai_eval on git.drupalcode.org).
Each schema's `$id` is the download address of the release tag that ships it,
so this repo pins one tag and loads the files from there instead of keeping
copies that drift (#3589027). To move to a newer release, change AI_EVAL_TAG.
Pin a release tag, never a branch: a branch's files name the next tag in
their `$id`, and a branch can change under every open merge request.

Downloads are cached in evals/.schema-cache/<tag>/ (gitignored). A tag never
changes, so a cached file stays valid and repeat runs work offline. Every
file, cached or downloaded, must be a JSON object whose `$id` is its address.
"""

from __future__ import annotations

import http.client
import json
import os
import tempfile
import time
import urllib.error
import urllib.request
from pathlib import Path

AI_EVAL_TAG = "1.1.0-beta3"
NAMES = ("dataset.schema.json", "rubric.schema.json")
URL = "https://git.drupalcode.org/project/ai_eval/-/raw/{tag}/schema/{name}"
CACHE = Path(__file__).resolve().parent / ".schema-cache"
MAX_BYTES = 1024 * 1024
ATTEMPTS = 3


class SchemaUnavailable(RuntimeError):
    """A schema could not be downloaded or did not match its address."""


def url(name: str, tag: str = AI_EVAL_TAG) -> str:
    return URL.format(tag=tag, name=name)


def _parse(body: str, address: str) -> dict:
    """The schema in `body`, or SchemaUnavailable if it is not the one at `address`."""
    try:
        schema = json.loads(body)
    except ValueError as e:
        raise SchemaUnavailable(f"{address}: not JSON ({e})") from e
    if not isinstance(schema, dict) or schema.get("$id") != address:
        found = schema.get("$id") if isinstance(schema, dict) else type(schema).__name__
        raise SchemaUnavailable(f"{address}: expected $id {address!r}, found {found!r}")
    return schema


def _download(address: str) -> str:
    request = urllib.request.Request(address, headers={"User-Agent": "ai-best-practices-evals"})
    for attempt in range(1, ATTEMPTS + 1):
        try:
            with urllib.request.urlopen(request, timeout=30) as response:
                raw = response.read(MAX_BYTES + 1)
            if len(raw) > MAX_BYTES:
                raise SchemaUnavailable(f"{address}: larger than {MAX_BYTES} bytes")
            return raw.decode("utf-8")
        except urllib.error.HTTPError as e:
            # Only rate limits and server errors are worth another try.
            if e.code != 429 and e.code < 500 or attempt == ATTEMPTS:
                raise SchemaUnavailable(f"could not load {address}: {e}") from e
        except (urllib.error.URLError, http.client.HTTPException, OSError, UnicodeDecodeError) as e:
            if attempt == ATTEMPTS:
                raise SchemaUnavailable(f"could not load {address}: {e}") from e
        time.sleep(attempt)
    raise AssertionError("unreachable")


def _store(cached: Path, body: str) -> None:
    """Cache `body` atomically. Best effort: a read-only checkout still works."""
    try:
        cached.parent.mkdir(parents=True, exist_ok=True)
        fd, tmp = tempfile.mkstemp(dir=cached.parent, prefix=f".{cached.name}.", suffix=".tmp")
        try:
            with os.fdopen(fd, "w", encoding="utf-8") as f:
                f.write(body)
            os.replace(tmp, cached)
        except BaseException:
            Path(tmp).unlink(missing_ok=True)
            raise
    except OSError:
        pass


def load(name: str, tag: str = AI_EVAL_TAG) -> dict:
    """Return the parsed schema `name` (one of NAMES) at `tag`."""
    if name not in NAMES or "/" in tag or ".." in tag:
        raise ValueError(f"unknown schema {name!r} at tag {tag!r}")
    address = url(name, tag)
    cached = CACHE / tag / name
    try:
        return _parse(cached.read_text(encoding="utf-8"), address)
    except (OSError, UnicodeDecodeError, SchemaUnavailable):
        pass  # Missing or bad cache: download it again.
    body = _download(address)
    schema = _parse(body, address)
    _store(cached, body)
    return schema
