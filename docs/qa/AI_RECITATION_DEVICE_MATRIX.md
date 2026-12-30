# AI recitation — manual device matrix

Run before release when AI Recite, live transcription, or mic permissions change. Mark each row **Pass**, **Fail**, or **Blocked** (with notes).

## Environments

| Tier | Account | Daily AI checks |
|------|---------|-----------------|
| Free | fresh or capped test user | 5/day |
| Premium | subscribed test user | 20/day |
| Premium Plus | subscribed test user | unlimited |

Use HTTPS (staging or production). Local `localhost` is not a substitute for mobile Safari/Chrome permission behaviour.

## Matrix

| Device | Browser | Mic permission | Start AI check | Timeout (wait > processing limit) | Daily cap exhausted | End session cleanup (no frozen mushaf) |
|--------|---------|----------------|----------------|-----------------------------------|---------------------|----------------------------------------|
| iPhone | Safari | grant / deny / revoke mid-check | | | | |
| iPhone | Chrome | grant / deny | | | | |
| Android | Chrome | grant / deny | | | | |
| Android | Samsung Internet | grant | | | | |
| Desktop | Chrome | grant | | | | |
| Desktop | Safari (macOS) | grant | | | | |

## Learner-visible copy (expected)

- **Timeout:** recitation check timed out; mic connection closed; retry or practise without AI.
- **Cap:** today’s AI voice-check limit reached; upgrade or try again tomorrow (midnight UTC reset).
- **Last check:** banner before the final allowed check of the day.

## Feedback channels (after a check)

File under **AI Recitation feedback** or **Design / usability** from the account menu or post-session links:

- Correct marked wrong  
- Missed mistake  
- Wrong highlight  
- Recording problem  

## Notes template

```
Date:
Build / commit:
Tester:
Device + OS + browser version:
Tier:
Scenario:
Result:
Screenshot or screen recording:
```