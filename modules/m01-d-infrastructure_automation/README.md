# Module 01: Infrastructure Automation (`m01-d-infrastructure_automation`)

- **Target Region:** `us-east-1`
- **Mandatory Resource Prefix:** `m01-<participant_code>-*`

## Architecture Requirements

1. **VPC & Networking (`ch1` - 8 pts):**
   - Create a VPC named `m01-<participant_code>-vpc` with CIDR `10.10.0.0/16`.
   - Create at least 2 public subnets tagged `m01-<participant_code>-pub-a` and `m01-<participant_code>-pub-b`.
2. **S3 Artifact Storage (`ch2` - 4 pts):**
   - Create an S3 bucket starting with `m01-<participant_code>-bucket` with Versioning enabled.
3. **Compute & Security Group (`ch3` - 16 pts):**
   - Launch an EC2 instance tagged `m01-<participant_code>-web` in the VPC with a Security Group `m01-<participant_code>-sg` allowing TCP `80`.

<!-- CHALLENGE: ch1 | NAME: VPC & Subnets | HINTS_START -->
<!-- HINT: h1 | PENALTY: 10 | TITLE: VPC Tagging & CIDR -->
Ensure the VPC `Name` tag is exact: `m01-<participant_code>-vpc` and CIDR is `10.10.0.0/16`.
<!-- HINT_END -->
<!-- HINT: h2 | PENALTY: 20 | TITLE: Subnet Naming -->
Both subnets must be in `us-east-1` and have `Name` tags starting with `m01-<participant_code>-pub-`.
<!-- HINT_END -->
<!-- HINTS_END -->

<!-- CHALLENGE: ch2 | NAME: S3 Artifact Storage | HINTS_START -->
<!-- HINT: h1 | PENALTY: 10 | TITLE: S3 Versioning -->
Enable Bucket Versioning under Properties in the S3 Console for `m01-<participant_code>-bucket*`.
<!-- HINT_END -->
<!-- HINTS_END -->
