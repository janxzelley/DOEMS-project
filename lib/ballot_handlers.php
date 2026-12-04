<?php

function handleBallotAuditLog(array $data): string
{
    $line = sprintf(
        "[%s] AUDIT: voter #%d (%s) cast %d vote(s) in election #%d \"%s\"\n",
        $data['timestamp'],
        $data['voter_id'],
        $data['voter_name'],
        $data['vote_count'],
        $data['election_id'],
        $data['election_title']
    );

    $logFile = __DIR__ . '/../logs/votes.log';
    file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);

    return 'Audit log written';
}

function handleBallotTallyUpdate(array $data): string
{
    error_log(
        '[DOEMS] Vote tally needs refresh for election #' . $data['election_id']
        . ' ("' . $data['election_title'] . '") after voter #' . $data['voter_id']
    );

    return 'Tally refresh flagged';
}

function handleBallotConfirmation(array $data): string
{
    $_SESSION['ballot_confirmation'] = sprintf(
        'Thanks, %s! Your ballot for "%s" (%d vote%s) was recorded at %s.',
        $data['voter_name'],
        $data['election_title'],
        $data['vote_count'],
        $data['vote_count'] === 1 ? '' : 's',
        $data['timestamp']
    );

    return 'Confirmation prepared';
}
