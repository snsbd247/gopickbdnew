' Runs a batch file without a window (Task Scheduler, normal user). Usage: wscript run-hidden.vbs file.bat arg1 arg2 ...
Dim cmd, i
cmd = ""
For i = 0 To WScript.Arguments.Count - 1
    cmd = cmd & """" & WScript.Arguments(i) & """ "
Next
WScript.Quit CreateObject("WScript.Shell").Run("cmd /c """ & cmd & """", 0, True)
