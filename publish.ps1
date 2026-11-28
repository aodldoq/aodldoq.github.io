# Run in the local Windows user session. Credentials are never saved to this folder.
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
$repoName = 'aodldoq.github.io'
$repoUrl = 'https://github.com/aodldoq/aodldoq.github.io.git'

try {
    Get-Command git -ErrorAction Stop | Out-Null
    Write-Host 'Sign in to GitHub as aodldoq in your browser.'
    git credential-manager github login --username aodldoq --browser
    if ($LASTEXITCODE -ne 0) { throw 'GitHub sign-in did not complete.' }
    $credentialLines = "protocol=https`nhost=github.com`nusername=aodldoq`n`n" | git credential fill 2>$null
    $passwordLine = $credentialLines | Where-Object { $_ -like 'password=*' } | Select-Object -First 1
    if (-not $passwordLine) { throw 'GitHub authentication is required.' }
    $headers = @{
        Authorization = 'Bearer ' + $passwordLine.Substring(9)
        Accept = 'application/vnd.github+json'
        'User-Agent' = 'JunyoungPortfolio-Deploy'
        'X-GitHub-Api-Version' = '2022-11-28'
    }
    $credentialLines = $null
    $passwordLine = $null
    $account = Invoke-RestMethod -Uri 'https://api.github.com/user' -Headers $headers
    if ($account.login -ne 'aodldoq') { throw 'Please sign in with the aodldoq account.' }

    $repository = $null
    try {
        $repository = Invoke-RestMethod -Uri "https://api.github.com/repos/aodldoq/$repoName" -Headers $headers
    } catch {
        if ([int]$_.Exception.Response.StatusCode -ne 404) { throw }
    }
    if ($repository -and $repository.size -gt 0) {
        throw 'The target repository already contains files. Stopped to protect existing work.'
    }
    if (-not $repository) {
        $body = @{name=$repoName; description='junyoung seo graphic design portfolio'; private=$false; auto_init=$false} | ConvertTo-Json
        Invoke-RestMethod -Method Post -Uri 'https://api.github.com/user/repos' -Headers $headers -ContentType 'application/json' -Body $body | Out-Null
    }
    if (-not (Test-Path -LiteralPath '.git')) {
        git init -b main
        if ($LASTEXITCODE -ne 0) { throw 'git init failed.' }
    }
    git config user.name 'junyoung seo'
    git config user.email '247651634+aodldoq@users.noreply.github.com'
    git add -- .github .gitignore README.md source scripts publish.ps1 publish.cmd
    if ($LASTEXITCODE -ne 0) { throw 'git add failed.' }
    git diff --cached --quiet
    if ($LASTEXITCODE -eq 1) {
        git commit -m 'Prepare Are.na portfolio for GitHub Pages'
        if ($LASTEXITCODE -ne 0) { throw 'git commit failed.' }
    } elseif ($LASTEXITCODE -ne 0) { throw 'Could not inspect staged changes.' }
    $remoteNames = @(git remote)
    if ($remoteNames -contains 'origin') {
        $remoteUrl = git remote get-url origin
        if ($remoteUrl -ne $repoUrl) { throw 'Unexpected origin URL. Stopped.' }
    } else {
        git remote add origin $repoUrl
        if ($LASTEXITCODE -ne 0) { throw 'Could not add origin.' }
    }
    git push --set-upstream origin main
    if ($LASTEXITCODE -ne 0) { throw 'Push failed. Remote history was not overwritten.' }

    $pagesBody = @{build_type='workflow'} | ConvertTo-Json
    $pagesUri = "https://api.github.com/repos/aodldoq/$repoName/pages"
    try {
        Invoke-RestMethod -Method Post -Uri $pagesUri -Headers $headers -ContentType 'application/json' -Body $pagesBody | Out-Null
    } catch {
        if ([int]$_.Exception.Response.StatusCode -ne 409) { throw }
        Invoke-RestMethod -Method Put -Uri $pagesUri -Headers $headers -ContentType 'application/json' -Body $pagesBody | Out-Null
    }
    $dispatchUri = "https://api.github.com/repos/aodldoq/$repoName/actions/workflows/pages.yml/dispatches"
    for ($attempt = 0; $attempt -lt 6; $attempt++) {
        try {
            Invoke-RestMethod -Method Post -Uri $dispatchUri -Headers $headers -ContentType 'application/json' -Body '{"ref":"main"}' | Out-Null
            break
        } catch {
            if ([int]$_.Exception.Response.StatusCode -ne 404 -or $attempt -eq 5) { throw }
            Start-Sleep -Seconds 3
        }
    }
    Write-Host 'Uploaded. GitHub is building the portfolio.'
    Write-Host 'Progress: https://github.com/aodldoq/aodldoq.github.io/actions'
    Write-Host 'Website after success: https://aodldoq.github.io/'
    Start-Process 'https://github.com/aodldoq/aodldoq.github.io/actions'
} catch {
    Write-Host ('Stopped: ' + $_.Exception.Message) -ForegroundColor Red
    exit 1
} finally {
    $headers = $null
    $credentialLines = $null
    $passwordLine = $null
}
