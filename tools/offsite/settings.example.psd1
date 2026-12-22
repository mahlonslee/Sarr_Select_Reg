# Settings of copy-backups.ps1. Copy this file to D:\Sarr_Select_Reg\Backups\settings.psd1
# and change the copy. No password belongs here: the PC signs in to the host with a key
# file, and only the key file's place is written down.
@{
    # Where the copies are kept: one folder in it for each source.
    BackupFolder = 'D:\Sarr_Select_Reg\Backups'

    # How many copies of each source to keep. Older ones are deleted only after a run
    # with no problem at all. 0 keeps them all.
    Keep = 12

    # The site on this PC.
    ThisPC = @{
        SiteFolder = 'C:\xampp\htdocs\Sarr_Select_Reg'
        Php        = 'C:\xampp\php\php.exe'
        # How many of the newest backups to bring over, when they are not on D: yet.
        Newest     = 12
        # A newest good backup older than this many days is reported as a problem.
        MaxAgeDays = 8
    }

    # The site on the web host. Fill this in when there is a host.
    Host = @{
        Address      = 'ssh.example.com'
        Port         = 22
        User         = 'user-name-on-the-host'
        RemoteFolder = 'site-folder/storage/backups'
        KeyFile      = 'C:\Users\<you>\.ssh\sarr_backup'
        # Each backup is a full copy, so one a week is enough.
        Newest       = 1
        MaxAgeDays   = 2
    }
}
