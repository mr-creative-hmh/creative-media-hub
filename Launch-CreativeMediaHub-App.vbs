Set WshShell = CreateObject("WScript.Shell")
Set Fso = CreateObject("Scripting.FileSystemObject")
RootDir = Fso.GetParentFolderName(WScript.ScriptFullName)
BatPath = Fso.BuildPath(RootDir, "Start-CreativeMediaHub.bat")
WshShell.Run Chr(34) & BatPath & Chr(34) & " --app --silent", 0, False
