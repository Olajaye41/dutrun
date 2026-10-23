# Dutrun Site Analytics Tracking Plan

## Overview

- Tool: Dutrun first-party analytics API and admin dashboard
- Scope: public Dutrun site and the hand-fans order page
- Retention: managed with the backend database backup/retention policy
- Privacy: no raw IP address, user-agent, customer identity, or full referrer URL is stored

## Events

| Event name | Description | Properties | Trigger |
| --- | --- | --- | --- |
| `page_viewed` | A visitor loads a public page or changes route in the public SPA | `path`, `page_title`, `referrer_host`, `source`, `medium`, `campaign`, `session_id`, `device_type` | Initial page load and SPA history changes |

## Definitions

- Visits are page-view events.
- Unique visitors are distinct anonymous first-party session IDs with a 30-minute inactivity window.
- Direct traffic is a page view without a UTM source.
- Referrers are reduced server-side to hostname only.

## Admin decisions supported

- Which public pages attract the most attention?
- Is traffic growing over the selected 7–90 day window?
- Which campaign/source and device mix should receive marketing attention?
- Which pages should receive stronger conversion calls to action?
