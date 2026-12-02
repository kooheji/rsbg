# Security policy

Report vulnerabilities through [GitHub's private reporting form](https://github.com/kooheji/rsbg/security/advisories/new). Include the affected version, a concise description and the expected impact. Please avoid posting sensitive details in public issues.

The proxy accepts public RuneScape names, fetches only the two hard-coded HTTPS HiScores endpoints and applies per-client and shared upstream limits. Its local cache stores public stats and short-lived rate-limit counters. Server access logs are controlled by the hosting provider. See [deployment guidance](DEPLOYMENT.md) for edge mitigation and trusted client-IP setup.
