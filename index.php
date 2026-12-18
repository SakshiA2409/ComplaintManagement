<?php
session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "complaint_db");

if ($conn->connect_error) {
    die("Database connection failed");
}


// --------------------------------
// REST API: GET AND POST COMPLAINTS
// --------------------------------

if (isset($_GET['api'])) {

    header("Content-Type: application/json");

    // Check login
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(["message" => "Please login first"]);
        exit;
    }

    $api = $_GET['api'];

    // GET: Display complaints
    if ($api == "complaints" && $_SERVER['REQUEST_METHOD'] == "GET") {

        if ($_SESSION['role'] == "admin") {

            $sql = "SELECT complaints.*, users.name
                    FROM complaints
                    JOIN users ON complaints.user_id = users.id
                    ORDER BY complaints.id DESC";

            $result = $conn->query($sql);

        } else {

            $user_id = $_SESSION['user_id'];

            $stmt = $conn->prepare(
                "SELECT * FROM complaints WHERE user_id = ? ORDER BY id DESC"
            );

            $stmt->bind_param("i", $user_id);
            $stmt->execute();

            $result = $stmt->get_result();
        }

        $complaints = [];

        while ($row = $result->fetch_assoc()) {
            $complaints[] = $row;
        }

        echo json_encode($complaints);
        exit;
    }


    // POST: Submit a new complaint
    if ($api == "complaints" && $_SERVER['REQUEST_METHOD'] == "POST") {

        $data = json_decode(file_get_contents("php://input"), true);

        $category = trim($data['category'] ?? '');
        $description = trim($data['description'] ?? '');

        if ($category == "" || $description == "") {
            http_response_code(400);
            echo json_encode(["message" => "All fields are required"]);
            exit;
        }

        $complaint_id = "CMP" . time() . rand(10, 99);
        $user_id = $_SESSION['user_id'];

        $stmt = $conn->prepare(
            "INSERT INTO complaints
            (complaint_id, user_id, category, description)
            VALUES (?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "siss",
            $complaint_id,
            $user_id,
            $category,
            $description
        );

        if ($stmt->execute()) {

            echo json_encode([
                "message" => "Complaint submitted successfully",
                "complaint_id" => $complaint_id
            ]);

        } else {

            http_response_code(500);
            echo json_encode(["message" => "Something went wrong"]);
        }

        exit;
    }


    // POST: Admin updates complaint status
    if ($api == "update_status" && $_SERVER['REQUEST_METHOD'] == "POST") {

        if ($_SESSION['role'] != "admin") {
            http_response_code(403);
            echo json_encode(["message" => "Admin access required"]);
            exit;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        $id = intval($data['id'] ?? 0);
        $status = $data['status'] ?? '';

        $allowed_statuses = ["Pending", "In Progress", "Resolved"];

        if ($id <= 0 || !in_array($status, $allowed_statuses)) {
            http_response_code(400);
            echo json_encode(["message" => "Invalid complaint or status"]);
            exit;
        }

        $stmt = $conn->prepare(
            "UPDATE complaints SET status = ? WHERE id = ?"
        );

        $stmt->bind_param("si", $status, $id);
        $stmt->execute();

        echo json_encode(["message" => "Complaint status updated"]);
        exit;
    }

    http_response_code(404);
    echo json_encode(["message" => "API not found"]);
    exit;
}


// --------------------------------
// USER REGISTRATION
// --------------------------------

if (isset($_POST['register'])) {

    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        "INSERT INTO users (name, email, password) VALUES (?, ?, ?)"
    );

    $stmt->bind_param("sss", $name, $email, $password);

    if ($stmt->execute()) {
        $message = "Registration successful. Please login.";
    } else {
        $message = "Email already registered or registration failed.";
    }
}


// --------------------------------
// USER LOGIN
// --------------------------------

if (isset($_POST['login'])) {

    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $conn->prepare(
        "SELECT * FROM users WHERE email = ?"
    );

    $stmt->bind_param("s", $email);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows == 1) {

        $user = $result->fetch_assoc();

        if (password_verify($password, $user['password'])) {

            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['role'] = $user['role'];

            header("Location: index.php");
            exit;

        } else {
            $message = "Incorrect password";
        }

    } else {
        $message = "User not found";
    }
}


// --------------------------------
// LOGOUT
// --------------------------------

if (isset($_GET['logout'])) {

    session_destroy();

    header("Location: index.php");
    exit;
}


// Escape output before displaying it
function clean($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Online Complaint Management System</title>

    <link rel="stylesheet" href="style.css">

</head>

<body>

<header>

    <h2>Complaint Management System</h2>

    <nav>

        <?php if (isset($_SESSION['user_id'])) { ?>

            <span>Welcome, <?php echo clean($_SESSION['name']); ?></span>

            <a href="index.php?logout=1">Logout</a>

        <?php } ?>

    </nav>

</header>


<main>

<?php if (isset($message)) { ?>

    <p class="message"><?php echo clean($message); ?></p>

<?php } ?>


<?php if (!isset($_SESSION['user_id'])) { ?>

    <!-- Registration and Login -->

    <div class="container">

        <div class="card">

            <h2>User Registration</h2>

            <form method="POST">

                <input type="text" name="name"
                       placeholder="Full Name" required>

                <input type="email" name="email"
                       placeholder="Email Address" required>

                <input type="password" name="password"
                       placeholder="Password" required>

                <button type="submit" name="register">
                    Register
                </button>

            </form>

        </div>


        <div class="card">

            <h2>User Login</h2>

            <form method="POST">

                <input type="email" name="email"
                       placeholder="Email Address" required>

                <input type="password" name="password"
                       placeholder="Password" required>

                <button type="submit" name="login">
                    Login
                </button>

            </form>

        </div>

    </div>


<?php } else { ?>


    <?php if ($_SESSION['role'] == "user") { ?>

        <!-- USER DASHBOARD -->

        <div class="card">

            <h2>Submit a Complaint</h2>

            <form id="complaintForm">

                <label>Complaint Category</label>

                <select id="category" required>

                    <option value="">Select Category</option>
                    <option value="Electricity">Electricity</option>
                    <option value="Water">Water</option>
                    <option value="Road">Road</option>
                    <option value="Cleanliness">Cleanliness</option>
                    <option value="Other">Other</option>

                </select>


                <label>Complaint Description</label>

                <textarea id="description"
                          placeholder="Enter your complaint"
                          required></textarea>

                <button type="submit">Submit Complaint</button>

            </form>

            <p id="response"></p>

        </div>


        <div class="card">

            <h2>My Complaints</h2>

            <table>

                <thead>

                    <tr>
                        <th>Complaint ID</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Status</th>
                    </tr>

                </thead>

                <tbody id="complaintList"></tbody>

            </table>

        </div>


    <?php } else { ?>


        <!-- ADMIN DASHBOARD -->

        <div class="card">

            <h2>Admin Dashboard</h2>

            <p>View complaints and update their status.</p>

            <table>

                <thead>

                    <tr>
                        <th>Complaint ID</th>
                        <th>User</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Update</th>
                    </tr>

                </thead>

                <tbody id="complaintList"></tbody>

            </table>

        </div>


    <?php } ?>


<?php } ?>

</main>


<script>

// --------------------------------
// FETCH COMPLAINTS USING REST API
// --------------------------------

async function loadComplaints() {

    const response = await fetch("index.php?api=complaints");

    if (!response.ok) {
        return;
    }

    const complaints = await response.json();

    const list = document.getElementById("complaintList");

    if (!list) return;

    list.innerHTML = "";

    complaints.forEach(function(c) {

        const row = document.createElement("tr");

        <?php if (isset($_SESSION['role']) && $_SESSION['role'] == "admin") { ?>

            row.innerHTML = `
                <td>${c.complaint_id}</td>
                <td>${escapeHTML(c.name)}</td>
                <td>${escapeHTML(c.category)}</td>
                <td>${escapeHTML(c.description)}</td>
                <td>${escapeHTML(c.status)}</td>
                <td>
                    <select id="status${c.id}">
                        <option value="Pending">Pending</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Resolved">Resolved</option>
                    </select>

                    <button onclick="updateStatus(${c.id})">
                        Update
                    </button>
                </td>
            `;

            list.appendChild(row);

            document.getElementById("status" + c.id).value = c.status;

        <?php } else { ?>

            row.innerHTML = `
                <td>${escapeHTML(c.complaint_id)}</td>
                <td>${escapeHTML(c.category)}</td>
                <td>${escapeHTML(c.description)}</td>
                <td>${escapeHTML(c.status)}</td>
            `;

            list.appendChild(row);

        <?php } ?>

    });

}


// --------------------------------
// SUBMIT COMPLAINT USING JSON API
// --------------------------------

const complaintForm = document.getElementById("complaintForm");

if (complaintForm) {

    complaintForm.addEventListener("submit", async function(event) {

        event.preventDefault();

        const category = document.getElementById("category").value;

        const description = document.getElementById("description").value;

        const response = await fetch("index.php?api=complaints", {

            method: "POST",

            headers: {
                "Content-Type": "application/json"
            },

            body: JSON.stringify({
                category: category,
                description: description
            })

        });

        const result = await response.json();

        document.getElementById("response").innerText =
            result.message +
            (result.complaint_id ? " Your Complaint ID: " + result.complaint_id : "");

        if (response.ok) {
            complaintForm.reset();
            loadComplaints();
        }

    });

}


// --------------------------------
// ADMIN UPDATES COMPLAINT STATUS
// --------------------------------

async function updateStatus(id) {

    const status = document.getElementById("status" + id).value;

    const response = await fetch("index.php?api=update_status", {

        method: "POST",

        headers: {
            "Content-Type": "application/json"
        },

        body: JSON.stringify({
            id: id,
            status: status
        })

    });

    const result = await response.json();

    alert(result.message);

    loadComplaints();

}


// Safely display text inside HTML
function escapeHTML(value) {

    const element = document.createElement("div");

    element.textContent = value ?? "";

    return element.innerHTML;

}


// Load complaints when dashboard opens
loadComplaints();

</script>

</body>

</html>