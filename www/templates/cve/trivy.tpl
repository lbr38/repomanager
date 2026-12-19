{{- /*
    Output of the vulnerabilities found by Trivy, read by Controllers\Cve\Scan\Scan (fields separated by tabs):
    - one line per vulnerability found in a package: M, package reference (bom-ref), vulnerability Id, fixed version, status, severity
    - one line per vulnerability, after its first match: V, vulnerability Id, details (JSON)
    The details are printed once per vulnerability: the JSON format of Trivy repeats them for each package (10 times bigger)
*/ -}}
{{- $seen := dict -}}
{{- range . -}}
{{- range .Vulnerabilities -}}
M	{{ .PkgIdentifier.BOMRef }}	{{ .VulnerabilityID }}	{{ .FixedVersion }}	{{ .Status }}	{{ .Severity }}
{{ if not (hasKey $seen .VulnerabilityID) -}}
{{- $_ := set $seen .VulnerabilityID true -}}
V	{{ .VulnerabilityID }}	{{ dict "title" .Title "description" .Description "severity" .Severity "cvss" .CVSS "published" .PublishedDate "modified" .LastModifiedDate "url" .PrimaryURL "references" .References "cwe" .CweIDs "vendor_severity" .VendorSeverity | toJson }}
{{ end -}}
{{- end -}}
{{- end -}}
