# Module 04: VPC Routing Troubleshooting (`m04-t-vpc_routing_troubleshooting`)

- **Target Region:** `us-east-1`
- **Mandatory Resource Prefix:** `m04-<participant_code>-*`

## Troubleshooting Objectives

1. **Internet Gateway Attachment (`ch1` - 8 pts):**
   - Ensure `m04-<participant_code>-igw` is attached to `m04-<participant_code>-vpc` and has a default route `0.0.0.0/0` in the public route table.
2. **NACL & Security Group Fix (`ch2` - 16 pts):**
   - Ensure `m04-<participant_code>-sg` permits inbound HTTPS (`443`) from `0.0.0.0/0`.

<!-- CHALLENGE: ch1 | NAME: Internet Gateway & Route | HINTS_START -->
<!-- HINT: h1 | PENALTY: 10 | TITLE: Check Route Table -->
Verify that the public route table has `0.0.0.0/0` pointing to `igw-*` and is associated with the public subnet.
<!-- HINT_END -->
<!-- HINTS_END -->

<!-- CHALLENGE: ch2 | NAME: Security Group Inbound | HINTS_START -->
<!-- HINT: h1 | PENALTY: 15 | TITLE: Port 443 Rule -->
Add an inbound rule for TCP `443` from `0.0.0.0/0` on `m04-<participant_code>-sg`.
<!-- HINT_END -->
<!-- HINTS_END -->
