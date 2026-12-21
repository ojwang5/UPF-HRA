# UPF File Management System — User Guide

## Registry, Movement and Digital Records (Mode B)

**Version:** 1.0  
**Audience:** Overall Registry In-Charge, Officers-in-Charge (OCs), movement officers, inventory officers and authorised readers

---

## 1. Getting in

1. Open the HRAS login page and sign in with your **normal HRAS username and password**.
2. Ordinary staff continue to the HRMS dashboard. If you have a File Management role, use the short **File Mgmt** entry in the sidebar. There is no mode switch in the top bar.
3. A **Super Administrator** will see an extra screen titled **Additional Authentication Required**. Enter the **same HRAS password**, choose **Show** if you want to see what you typed, then click **Verify and Continue**.
   - **Cancel** returns you to the HRAS dashboard.
   - Five wrong attempts lock verification for 15 minutes.
4. When the banner reads **FILE MANAGEMENT MODE ACTIVE**, you can work in the registries. Your authorisation expires after two hours, or after 15 minutes of inactivity; you will be asked to verify again.
5. **RETURN TO HRAS MODE** exits File Management without signing you out. Simply close the browser or use **Sign out** to end the session.

> File-only registry accounts go straight to the File Management dashboard after login and do not see HRMS menus.

### Registry responsibility

The **Overall Registry In-Charge** is in charge of all four registries. Each registry has its own Officer-in-Charge:

- **OC AP**
- **OC Open Registry**
- **OC Confidential**
- **OC Pension**

An OC can work only in their own registry. Only the Overall Registry In-Charge or the Super Administrator can work across all four, including Confidential.

---

## 2. The dashboard

The dashboard shows **live** numbers from the database:

- Total registered files and the four registry counts.
- Files outside the registry, overdue returns, missing files.
- Pending approvals, awaiting return, acknowledgement outstanding.
- Digital document count.
- Charts: registration by registry, rank distribution, monthly registration and movement trend, internal vs external movements, storage utilisation, and overdue by destination.
- **Recent file activity** and an **Action queue** of items needing attention.

Click any card or chart label to jump to the relevant register or list.

---

## 3. Finding a file

- Use **Universal Search** to search by file number, force/service number, officer name, rank, registry, location or movement reference.
- **AP Registry**, **Open Registry**, **Confidential Registry** and **Pension Registry** show only the files in that registry and only those your role is allowed to see.
- AP and Pension files are arranged by **force number, ascending**. Open and Confidential files are grouped **alphabetically by officer name** and arranged A–Z.
- Open a file to see its detail page: officer information, registry, condition, home/current location, QR label, movement history, digital documents, a full timeline and an **Action notifications** card showing every tracked action on that file.

---

## 4. Registering a file

1. Open **Register File**.
2. Enter the officer's **Force/Service number** and use **Lookup** to confirm the person from the existing HR records.
3. Personnel are read live from HRAS. Civilian through HCM default to AP; AIP and above default to Open. Standard rank assignments are fixed, while an administrator can map additional rank names. Unmapped ranks cannot be registered until mapped. Pension files are created through authorised transfers, not direct registration.
4. Choose the opening date, physical condition and remarks.
5. For a **Confidential** file you must also select the officer's original **Open Registry** file and enter an authorisation reference. The two files remain linked.
6. Optionally select a storage box. Save.

Each registration is written to the registry history and audit trail.

---

## 5. Moving a file

### 5.1 Request

**Request Movement** → choose the file, movement type (internal or external), destination, recipient, purpose, dispatch date and expected return date.

- For an external movement, choose an active institution from **External Institutions**.
- You cannot request a movement while the file already has an active movement — that includes a file that has been acknowledged but not yet physically returned.

The request is created with status **Awaiting approval**. Nothing has left the registry.

### 5.2 Approve

**Approvals** lists pending requests. The Overall Registry In-Charge, a registry OC with approval rights, or an administrator approves or rejects with notes. A file cannot be dispatched without this step.

### 5.3 Dispatch

**Movement Register** → open the approved movement → **Dispatch**, entering a dispatch reference and the dispatching officer. The file's status changes to **Outside registry** and its location becomes the destination.

### 5.4 Acknowledge

The receiving side records an acknowledgement reference. The file is still out of the registry until a return is recorded.

### 5.5 Return

Open the movement and choose **Return**, entering the return date, condition and remarks (for example whether the file was damaged). The file returns to its **home registry** and its original storage address is restored.

Before dispatch, a pending or approved movement may be **Cancelled**; the history is retained.

---

## 6. Physical storage and QR

**Storage Hierarchy** maintains the address chain. OCs see and manage only the storage structures in their entitled registry:

```
REGISTRY → ROOM → CABINET → RACK → SHELF → BOX → FILE
```

Each file stores both its **home** and **current** address. When a file returns from a movement, the home address is restored automatically.

**QR Labels & Scan** generates a QR label for a file. **QR Verification** reads the token and shows which file it belongs to and where it should be.

**Inventory Verification** starts a counting session for an authorised registry and room, lists files in that registry, and lets you mark each as found or missing with its condition. Sessions, files and boxes must all match the same registry. Missing or damaged files create alerts automatically.

---

## 7. Digital documents

Open a file → **Documents** → **Upload**:

- Accepted: PDF, PNG, JPG, JPEG up to 10 MB (configurable).
- Files are validated by extension, declared MIME, detected MIME and file signature — disguised executables are rejected.
- Uploaded content is encrypted and stored outside the web-accessible folder.
- Uploading another document of the same category creates a **new version**; older versions remain available in the history.
- Every upload receives a unique **Document ID** such as `DOC/2026/4F3A9C21B7`. You can quote this ID when asking for a document; the register, document detail and file detail all show it. The file detail also shows how many documents are current and how many have ever been added (including old versions).
- Use **Camera / page capture** to photograph a physical page with the browser camera and attach the JPG directly to the upload; **Choose file** remains available for existing scans.
- **Preview**, **Download** and **Delete** are permission-controlled and every access is audited.

---

## 8. Confidential files and pension

- **Confidential Control** lists confidential copies, their original Open file, the authorisation reference and who authorised them.
- **Pension Transfers** requests and approves a permanent move of a file into the Pension Registry. The complete chain of previous registries is preserved; the file is never duplicated.

---

## 9. Alerts and reports

**Alerts & Overdue** shows:

| Alert | Meaning |
|-------|---------|
| Overdue | Expected return date has passed |
| Due soon | Return date falls inside the warning window |
| Unacknowledged | No recipient acknowledgement recorded |
| Missing / Damaged | Physical condition problem |
| Pending approval | Movement request awaiting authorisation |
| Not verified | Physical verification overdue |

Open an alert to jump to the file or movement, then resolve or escalate it.

**Reports & Exports** produces registry, movement, institution and alert reports with filters and **PDF** or **Excel-compatible (.xls)** export.

**Audit Trail** shows who did what and when. The Overall Registry In-Charge and administrators should review it regularly.

---

## 10. Tips and rules

- Standard rank mappings are fixed: Civilian–HCM to AP and AIP+ to Open. Additional rank names must be mapped by an administrator before registration.
- Always record acknowledgement and return. Until the return is recorded, the file is still considered out and cannot be moved again.
- Confidential files must always point back to an original Open file for the same officer.
- If you see **Access denied**, your role does not have that permission or registry. Ask the Super Administrator to adjust your role.
- If your mode banner expires, re-open **File Mgmt** and verify your password again; no work is lost.
- In **Users & Roles**, authorised administrators can reset an account password or revoke its File Management roles and permission overrides. Revoking access keeps the shared HRAS account; it does not delete the account. A dedicated File Management account cannot sign in again until it is assigned a role. HRAS Super Administrators retain inherent File Management access.

---

## 11. Personnel file requests (DPC and above)

Officers from **DPC (Division Commander) upwards** can ask File Management for a personnel file belonging to an officer under their command.

- In HRAS, open **Personnel File Requests** in the sidebar.
- Choose an officer under your command, give the reason and (optionally) the date the file is needed, then submit. Only files held in the registry and not already out on a request or movement can be selected.
- File Management reviews the request. Once it is **approved** and **released**, you acknowledge receipt from the same page.
- When you send the file back, click **Confirm return**. File Management receives the file back into the registry, restores its home storage address and closes the request.
- Confidential files are not requested through this module; use the Confidential Control process instead.

File Management staff manage requests from **Personnel File Requests** inside the File Management mode (Movement section). The register shows every request, its requester, the officer, the purpose and the status, with actions to approve/reject, release, receive back or cancel.

## 12. Transfer reason and responsibility

On the HRAS **Transfers** page:

- **Reason** is a fixed list: Normal, Reversion, Upgrade, Investigation.
- **Responsibility** is chosen from master data maintained by the Super Administrator under **Responsibilities**. Other users can only select active responsibilities and cannot add or edit them. A responsibility already used on a transfer cannot be deleted; deactivate it instead.

---

## 13. Office file flow (no file request needed)

Sometimes the registry must send a file to an office without waiting for a personnel file request. Use **Office File Flow** in the Movement section.

### 13.1 Setup (Overall Registry In-Charge or Super Administrator)

Open **Office Flow Setup** in Administration to:

1. **Register movement reasons** such as Loan Application, Transfer, Study Leave, Study Permission, Medical, Disciplinary and Other. Mark a reason active/inactive and whether it requires action by default.
2. **Register destination offices** such as CP/HRM, Director/HRA, Director Legal and CP/Legal, and group them under the correct directorate.
3. **Assign office users** who should receive the action notification and be allowed to record the office's action or forward the file onward.

### 13.2 Forward a file

Open a file in the registry and click **Forward to office**, or open **Office File Flow → Forward a file**. Choose the file, recorded reason, destination office, expected return date and any registry note. The file is recorded as dispatched immediately — there is no separate approval screen for this path.

### 13.3 Action and forward between offices

The assigned office receives an **Office action required** notification. Open the link to:

- Record the status as **Unactioned**, **Actioned** or **Optional — no action**, with notes.
- Forward the file to another registered office, recording the status it leaves with and the status the next office starts with.
- See the full handover chain, current office and expected return date.

Only the office currently holding the file can action or forward it. Registry in-charge and superadmins may intervene across offices.

### 13.4 Registry monitoring and return

The **Files with offices** list shows every forwarded file, its reason, the exact current office, where it came from, action status and expected return date. The same information appears on the file detail and movement detail pages. When the physical file comes back, an authorised registry user confirms the return in the office-flow page. The file returns to its home registry and original storage address, and the movement is closed.

---

*End of document.*
