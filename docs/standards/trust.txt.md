# JournalList publisher affiliations

Publish the associations, accounts and policies your newsroom has reviewed. The document is disabled by default. Replace the sample records before enabling it.

Path `/.well-known/trust.txt`. **Core level L2**.

```json
{
  "endpoints": {
    "trust.txt": {
      "enabled": false,
      "mode": "static",
      "records": [
        "belongto=https://press.example.org/",
        "social=https://social.example.org/News",
        "disclosure=/ethics/",
        "datatrainingallowed=no"
      ]
    }
  }
}
```

[JournalList 1.5](https://journallist.net/reference-document-for-trust-txt-specifications) requires a nonempty file. Supply one declaration per string. Core splits at the first equals sign and preserves order, repeated records and URL spelling. Each UTF-8 line ends with LF. Comments are outside this authoring profile.

| Variable | Supported value | Occurrences |
| --- | --- | --- |
| member, belongto, control, vendor, customer | HTTP or HTTPS URL without user information | Any |
| controlledby | Same URL rules | Zero or one |
| social | Account URL or acct, did or at URI | Any |
| disclosure | Root-relative path or absolute URL with a path on the publishing origin | Any |
| contact | Public single-line text such as a postal or email address | Any |
| datatrainingallowed | Literal yes or no | Zero or one |

All profiles accept HTTP and HTTPS. Prefer HTTPS. The local 256 KiB output limit matches CLI inspection. JournalList recommends at least 500 KiB for crawler parsing. Core rejects control characters and private key markers. Check contact details for sensitive data before publishing. The operator verifies affiliations, account ownership and training permissions.

Static output and dynamic GET use the same bytes and `text/plain; charset=utf-8`. HEAD omits the body. Other methods receive 405. Configure the legacy `/trust.txt` copy separately for backward compatibility. Core adds no root route, redirect or social page markup.
