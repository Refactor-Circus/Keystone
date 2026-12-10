VERDICT: PASS

Security review of the full diff against main found nothing at or above minor.

- Hook callbacks and tools come from trusted provider code. The diff adds no new input surface, and no request data reaches class resolution, paths, SQL or shell.
- Route fallbacks fail closed. Package::routeMiddleware() returns api and auth:api for any malformed value. routePrefix() keeps the existing root-mount behaviour.
- Hook failures are reported with report() and not exposed in responses. The server falls back to its declared tools, instructions and description.
- Request::persist() still authorizes before handling. Only the surface label changes, and it comes from in-process callers.
- Removing authorizeHistory() leaves no history route in Keystone. The hand-off is recorded in the spec: Keen must default-deny history when no rule is registered.
