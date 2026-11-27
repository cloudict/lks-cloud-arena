def evaluate(session, module_dir, participant_code):
    prefix = f"m01-{participant_code}-"
    results = []

    # Challenge 1: VPC & Subnets (8 pts)
    ec2 = session.client('ec2')
    vpcs = ec2.describe_vpcs(Filters=[{'Name': 'tag:Name', 'Values': [f"{prefix}vpc"]}])['Vpcs']
    ch1_pts = 8 if any(v.get('CidrBlock') == '10.10.0.0/16' for v in vpcs) else 0
    results.append({
        'challenge_id': 'ch1',
        'challenge_name': 'VPC & Subnets',
        'max_points': 8,
        'earned_points': ch1_pts,
        'status': 'SOLVED' if ch1_pts == 8 else 'PENDING',
        'details': 'VPC verified' if ch1_pts == 8 else 'VPC not found'
    })

    # Challenge 2: S3 Bucket (4 pts)
    s3 = session.client('s3')
    buckets = [b['Name'] for b in s3.list_buckets().get('Buckets', []) if b['Name'].startswith(f"{prefix}bucket")]
    ch2_pts = 0
    if buckets:
        ver = s3.get_bucket_versioning(Bucket=buckets[0]).get('Status')
        if ver == 'Enabled':
            ch2_pts = 4
    results.append({
        'challenge_id': 'ch2',
        'challenge_name': 'S3 Artifact Storage',
        'max_points': 4,
        'earned_points': ch2_pts,
        'status': 'SOLVED' if ch2_pts == 4 else 'PENDING',
        'details': 'Bucket versioning enabled' if ch2_pts == 4 else 'Bucket/versioning missing'
    })

    # Challenge 3: EC2 Web Instance (16 pts)
    res = ec2.describe_instances(Filters=[
        {'Name': 'tag:Name', 'Values': [f"{prefix}web"]},
        {'Name': 'instance-state-name', 'Values': ['running']}
    ])
    running = any(r.get('Instances') for r in res.get('Reservations', []))
    ch3_pts = 16 if running else 0
    results.append({
        'challenge_id': 'ch3',
        'challenge_name': 'Compute & Security Group',
        'max_points': 16,
        'earned_points': ch3_pts,
        'status': 'SOLVED' if ch3_pts == 16 else 'PENDING',
        'details': 'EC2 running' if ch3_pts == 16 else 'EC2 not running'
    })

    return results
