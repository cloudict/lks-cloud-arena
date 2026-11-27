def evaluate(session, module_dir, participant_code):
    prefix = f"m04-{participant_code}-"
    ec2 = session.client('ec2')
    results = []

    # Challenge 1: IGW attached
    igws = ec2.describe_internet_gateways(Filters=[{'Name': 'tag:Name', 'Values': [f"{prefix}igw"]}])['InternetGateways']
    attached = any(len(i.get('Attachments', [])) > 0 for i in igws)
    ch1_pts = 8 if attached else 0
    results.append({
        'challenge_id': 'ch1',
        'challenge_name': 'Internet Gateway & Route',
        'max_points': 8,
        'earned_points': ch1_pts,
        'status': 'SOLVED' if ch1_pts == 8 else 'PENDING',
        'details': 'IGW attached' if ch1_pts == 8 else 'IGW not attached'
    })

    # Challenge 2: SG 443
    sgs = ec2.describe_security_groups(Filters=[{'Name': 'group-name', 'Values': [f"{prefix}sg"]}])['SecurityGroups']
    has_443 = False
    for sg in sgs:
        for perm in sg.get('IpPermissions', []):
            if perm.get('FromPort') == 443 and perm.get('ToPort') == 443:
                has_443 = True
    ch2_pts = 16 if has_443 else 0
    results.append({
        'challenge_id': 'ch2',
        'challenge_name': 'Security Group Inbound',
        'max_points': 16,
        'earned_points': ch2_pts,
        'status': 'SOLVED' if ch2_pts == 16 else 'PENDING',
        'details': 'Port 443 open' if ch2_pts == 16 else 'Port 443 closed'
    })

    return results
