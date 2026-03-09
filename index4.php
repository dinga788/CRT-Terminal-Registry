<?php
ini_set('upload_max_filesize', '200M');
ini_set('post_max_size', '200M');
ini_set('max_execution_time', '300');
ini_set('max_input_time', '300');
ini_set('memory_limit', '256M');

session_start();

function uploadPhoto($file) {
    $errors = [];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        switch ($file['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $errors[] = 'ERROR: Photo exceeds maximum size';
                break;
            case UPLOAD_ERR_NO_FILE:
                $errors[] = 'ERROR: No photo uploaded';
                break;
            default:
                $errors[] = 'ERROR: Photo upload failed';
        }
        return ['success' => false, 'errors' => $errors];
    }
    
    if ($file['size'] > 2 * 1024 * 1024) {
        $errors[] = 'ERROR: Photo must be under 2MB';
    }
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
    if (!in_array($mimeType, $allowedTypes)) {
        $errors[] = 'ERROR: Photo must be JPG or PNG';
    }
    
    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }
    
    if (!file_exists('uploads/photos')) {
        mkdir('uploads/photos', 0777, true);
    }
    
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid('photo_') . '.' . $extension;
    $destination = 'uploads/photos/' . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return ['success' => true, 'filename' => $filename];
    } else {
        return ['success' => false, 'errors' => ['ERROR: Failed to save photo']];
    }
}

function uploadAdditionalFiles($files) {
    $uploadedFiles = [];
    $errors = [];
    
    if (empty($files['name'][0])) {
        $errors[] = 'ERROR: No additional files uploaded';
        return ['success' => false, 'errors' => $errors];
    }
    
    if (!file_exists('uploads/archives')) {
        mkdir('uploads/archives', 0777, true);
    }
    
    $allowedExtensions = ['zip', 'rar', '7z'];
    
    foreach ($files['name'] as $key => $name) {
        if ($files['error'][$key] === UPLOAD_ERR_OK) {
            if ($files['size'][$key] > 10 * 1024 * 1024) {
                $errors[] = "ERROR: File '$name' exceeds 10MB";
                continue;
            }
            
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            
            if (!in_array($extension, $allowedExtensions)) {
                $errors[] = "ERROR: File '$name' must be archive (ZIP/RAR/7z)";
                continue;
            }
            
            $filename = uniqid('archive_') . '.' . $extension;
            $destination = 'uploads/archives/' . $filename;
            
            if (move_uploaded_file($files['tmp_name'][$key], $destination)) {
                $uploadedFiles[] = [
                    'original_name' => $name,
                    'saved_name' => $filename,
                    'size' => $files['size'][$key]
                ];
            } else {
                $errors[] = "ERROR: Failed to save '$name'";
            }
        } else {
            $errors[] = "ERROR: Upload failed for '$name'";
        }
    }
    
    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }
    
    return ['success' => true, 'files' => $uploadedFiles];
}

function validateFormData($post, $group, $country, $address) {
    $errors = [];
    
    if (empty($post['surname'])) $errors[] = 'ERROR: Surname is required';
    if (empty($post['name'])) $errors[] = 'ERROR: Name is required';
    if (empty($post['patronymic'])) $errors[] = 'ERROR: Patronymic is required';
    
    if ($group === '403') {
        if (empty($country)) {
            $errors[] = 'ERROR: Country required for group 403';
        }
        if (empty($address)) {
            $errors[] = 'ERROR: Address required for group 403';
        }
    }
    
    if (!empty($post['email']) && !filter_var($post['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'ERROR: Invalid email format';
    }
    
    return $errors;
}

$showForm = true;
$userData = null;
$errors = [];
$bootComplete = false;

if (isset($_GET['boot']) && $_GET['boot'] === 'complete') {
    $bootComplete = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'surname' => $_POST['surname'] ?? '',
        'name' => $_POST['name'] ?? '',
        'patronymic' => $_POST['patronymic'] ?? '',
        'birth_date' => $_POST['birth_date'] ?? '',
        'gender' => $_POST['gender'] ?? '',
        'group' => $_POST['group'] ?? '',
        'country' => $_POST['country'] ?? '',
        'address' => $_POST['address'] ?? '',
        'phone' => $_POST['phone'] ?? '',
        'email' => $_POST['email'] ?? '',
        'hobbies' => $_POST['hobbies'] ?? [],
        'additional_info' => $_POST['additional_info'] ?? ''
    ];
    
    $errors = validateFormData($_POST, $formData['group'], $formData['country'], $formData['address']);
    
    if (isset($_FILES['photo'])) {
        $photoResult = uploadPhoto($_FILES['photo']);
        if ($photoResult['success']) {
            $formData['photo'] = $photoResult['filename'];
        } else {
            $errors = array_merge($errors, $photoResult['errors']);
        }
    } else {
        $errors[] = 'ERROR: Photo required';
    }
    
    if (isset($_FILES['additional_files'])) {
        $filesResult = uploadAdditionalFiles($_FILES['additional_files']);
        if ($filesResult['success']) {
            $formData['additional_files'] = $filesResult['files'];
        } else {
            $errors = array_merge($errors, $filesResult['errors']);
        }
    } else {
        $errors[] = 'ERROR: Additional files required';
    }
    
    if (empty($errors)) {
        $showForm = false;
        $userData = $formData;
    }
    
    $bootComplete = true;
}

$countries = [
    'RUSSIA', 'BELARUS', 'KAZAKHSTAN', 'USA', 'GERMANY', 'FRANCE', 'ITALY', 'SPAIN', 'CHINA', 'JAPAN'
];

$hobbies = [
    'SPORTS', 'MUSIC', 'DRAWING', 'PHOTOGRAPHY', 'PROGRAMMING', 'READING', 'TRAVELING', 'COOKING', 'DANCING', 'FISHING', 'LANGUAGES', 'YOGA', 'MOVIES', 'GAMES'
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TERMINAL REGISTRATION v1.0</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body, html {
            width: 100%;
            height: 100%;
            background: #000;
            font-family: 'Courier New', monospace;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            color: #33ff33;
            text-shadow: 0 0 5px #33ff33;
        }

        #crt {
            position: relative;
            z-index: 10;
            background: #7b8e78;
            width: 1280px;
            height: 900px;
            max-width: 1280px;
            max-height: 1024px;
            border-radius: 4em 4em 3.5em 3.5em;
            box-shadow: inset 0.25em 0.25em 2px rgba(255, 255, 255, 0.4), 
                        inset -0.25em -0.25em 2px rgba(0, 0, 0, 0.4),
                        0 0 0 2px #3a4a3a;
            font-size: 18px;
            transform: perspective(800px) rotateX(1deg) rotateY(0.5deg);
        }

        #crt::before {
            content: '';
            position: absolute;
            top: -30px;
            left: -30px;
            right: -30px;
            bottom: -30px;
            background: radial-gradient(ellipse at 50% 50%, 
                        transparent 50%, 
                        rgba(0, 0, 0, 0.3) 80%,
                        rgba(0, 0, 0, 0.7) 100%);
            border-radius: 6em;
            pointer-events: none;
            z-index: 5;
        }

        #crt::after {
            content: '';
            position: absolute;
            top: -20px;
            left: -20px;
            right: -20px;
            bottom: -20px;
            background: transparent;
            border-radius: 5em;
            box-shadow: inset 0 0 100px rgba(255, 255, 255, 0.2),
                        0 0 0 5px #2a3a2a,
                        0 0 50px rgba(0, 0, 0, 1);
            pointer-events: none;
            z-index: 90;
        }

        #screen {
            position: relative;
            z-index: 20;
            width: calc(100% - 4em);
            height: calc(100% - 4em);
            margin-top: 2em;
            margin-left: 2em;
            background: #000;
            border-radius: 5em 5em 4em 4em;
            overflow: hidden;
            box-shadow: 0 0 1px 3px rgba(10, 10, 10, 1), inset 0 0 100px rgba(0,0,0,0.9);
            transform: perspective(600px) rotateX(1.2deg) rotateY(0.3deg);
        }

        .bulge-effect {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(ellipse at 50% 45%, 
                        transparent 40%, 
                        rgba(0, 0, 0, 0.25) 75%,
                        rgba(0, 0, 0, 0.7) 100%);
            border-radius: 5em 5em 4em 4em;
            pointer-events: none;
            z-index: 65;
            mix-blend-mode: multiply;
        }

        .big-dust-spot {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(ellipse at 20% 30%, rgba(140, 130, 100, 0.15) 0%, transparent 40%),
                        radial-gradient(ellipse at 80% 70%, rgba(120, 110, 80, 0.12) 0%, transparent 45%),
                        radial-gradient(ellipse at 45% 85%, rgba(100, 90, 60, 0.1) 0%, transparent 35%),
                        radial-gradient(ellipse at 70% 15%, rgba(150, 140, 110, 0.1) 0%, transparent 50%),
                        radial-gradient(ellipse at 15% 60%, rgba(130, 120, 90, 0.1) 0%, transparent 40%),
                        radial-gradient(ellipse at 90% 40%, rgba(110, 100, 70, 0.08) 0%, transparent 30%);
            pointer-events: none;
            z-index: 98;
            mix-blend-mode: multiply;
            opacity: 0.5;
            filter: blur(8px);
        }

        .grease-blotch {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(ellipse at 10% 20%, rgba(200, 180, 120, 0.12) 0%, transparent 30%),
                        radial-gradient(ellipse at 65% 35%, rgba(180, 160, 100, 0.1) 0%, transparent 35%),
                        radial-gradient(ellipse at 85% 75%, rgba(190, 170, 110, 0.08) 0%, transparent 40%),
                        radial-gradient(ellipse at 30% 60%, rgba(170, 150, 90, 0.09) 0%, transparent 30%),
                        radial-gradient(ellipse at 50% 50%, rgba(210, 190, 130, 0.1) 0%, transparent 45%),
                        radial-gradient(ellipse at 75% 90%, rgba(160, 140, 80, 0.07) 0%, transparent 35%);
            pointer-events: none;
            z-index: 97;
            mix-blend-mode: overlay;
            opacity: 0.4;
            filter: blur(10px);
        }

        .dust-layer {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle at 10% 15%, rgba(255, 255, 240, 0.1) 1px, transparent 1px),
                        radial-gradient(circle at 65% 35%, rgba(240, 255, 240, 0.08) 2px, transparent 2px),
                        radial-gradient(circle at 85% 75%, rgba(255, 255, 200, 0.09) 1px, transparent 1px),
                        radial-gradient(circle at 30% 60%, rgba(200, 255, 200, 0.1) 2px, transparent 2px),
                        radial-gradient(circle at 45% 25%, rgba(255, 255, 210, 0.07) 1px, transparent 1px),
                        radial-gradient(circle at 70% 85%, rgba(210, 255, 210, 0.08) 2px, transparent 2px),
                        radial-gradient(circle at 15% 80%, rgba(220, 255, 220, 0.09) 1px, transparent 1px),
                        radial-gradient(circle at 90% 45%, rgba(230, 255, 230, 0.06) 2px, transparent 2px),
                        radial-gradient(circle at 50% 50%, rgba(255, 255, 255, 0.05) 3px, transparent 3px);
            background-size: 200px 200px, 250px 250px, 180px 180px, 300px 300px, 220px 220px, 280px 280px, 240px 240px, 260px 260px, 350px 350px;
            pointer-events: none;
            z-index: 100;
            mix-blend-mode: screen;
            opacity: 0.5;
        }

        .grease-spots {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(ellipse at 15% 25%, rgba(255, 255, 180, 0.12) 0%, transparent 35%),
                        radial-gradient(ellipse at 75% 65%, rgba(240, 255, 180, 0.1) 0%, transparent 40%),
                        radial-gradient(ellipse at 40% 80%, rgba(255, 255, 150, 0.08) 0%, transparent 30%),
                        radial-gradient(ellipse at 60% 20%, rgba(220, 255, 170, 0.07) 0%, transparent 45%),
                        radial-gradient(ellipse at 85% 40%, rgba(250, 255, 160, 0.09) 0%, transparent 35%),
                        radial-gradient(ellipse at 25% 70%, rgba(200, 255, 140, 0.06) 0%, transparent 40%),
                        radial-gradient(ellipse at 95% 85%, rgba(230, 255, 190, 0.08) 0%, transparent 30%);
            pointer-events: none;
            z-index: 101;
            mix-blend-mode: overlay;
            opacity: 0.4;
            filter: blur(4px);
        }

        .big-stains {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(ellipse at 20% 30%, rgba(180, 180, 140, 0.1) 0%, transparent 50%),
                        radial-gradient(ellipse at 80% 70%, rgba(160, 160, 120, 0.08) 0%, transparent 45%),
                        radial-gradient(ellipse at 45% 20%, rgba(140, 140, 100, 0.06) 0%, transparent 40%),
                        radial-gradient(ellipse at 70% 80%, rgba(200, 200, 150, 0.07) 0%, transparent 55%),
                        radial-gradient(ellipse at 10% 60%, rgba(170, 170, 130, 0.05) 0%, transparent 35%);
            pointer-events: none;
            z-index: 99;
            mix-blend-mode: multiply;
            opacity: 0.25;
            filter: blur(8px);
        }

        .scratches-light {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: repeating-linear-gradient(45deg, 
                        transparent 0px,
                        transparent 15px,
                        rgba(255, 255, 255, 0.03) 15px,
                        rgba(255, 255, 255, 0.03) 16px,
                        transparent 16px,
                        transparent 30px),
                        repeating-linear-gradient(135deg, 
                        transparent 0px,
                        transparent 25px,
                        rgba(255, 255, 255, 0.02) 25px,
                        rgba(255, 255, 255, 0.02) 26px,
                        transparent 26px,
                        transparent 50px),
                        repeating-linear-gradient(75deg, 
                        transparent 0px,
                        transparent 40px,
                        rgba(255, 255, 255, 0.015) 40px,
                        rgba(255, 255, 255, 0.015) 41px,
                        transparent 41px,
                        transparent 80px);
            pointer-events: none;
            z-index: 102;
            mix-blend-mode: screen;
            opacity: 0.3;
        }

        .scratches-deep {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: repeating-linear-gradient(10deg, 
                        transparent 0px,
                        transparent 80px,
                        rgba(100, 100, 100, 0.05) 80px,
                        rgba(100, 100, 100, 0.05) 83px,
                        transparent 83px,
                        transparent 160px),
                        repeating-linear-gradient(100deg, 
                        transparent 0px,
                        transparent 120px,
                        rgba(80, 80, 80, 0.04) 120px,
                        rgba(80, 80, 80, 0.04) 123px,
                        transparent 123px,
                        transparent 240px),
                        repeating-linear-gradient(150deg, 
                        transparent 0px,
                        transparent 200px,
                        rgba(90, 90, 90, 0.03) 200px,
                        rgba(90, 90, 90, 0.03) 204px,
                        transparent 204px,
                        transparent 400px);
            pointer-events: none;
            z-index: 103;
            mix-blend-mode: multiply;
            opacity: 0.2;
        }

        .fingerprints {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle at 20% 35%, rgba(200, 200, 200, 0.05) 0%, transparent 25%),
                        radial-gradient(circle at 55% 70%, rgba(220, 220, 220, 0.04) 0%, transparent 30%),
                        radial-gradient(circle at 75% 25%, rgba(210, 210, 210, 0.03) 0%, transparent 22%),
                        radial-gradient(circle at 35% 85%, rgba(190, 190, 190, 0.03) 0%, transparent 28%),
                        radial-gradient(circle at 90% 55%, rgba(180, 180, 180, 0.02) 0%, transparent 20%),
                        radial-gradient(circle at 45% 40%, rgba(170, 170, 170, 0.02) 0%, transparent 15%);
            pointer-events: none;
            z-index: 104;
            mix-blend-mode: soft-light;
            opacity: 0.25;
            filter: blur(3px);
        }

        .hairs {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(15deg, 
                        transparent 0px,
                        transparent 200px,
                        rgba(150, 150, 150, 0.05) 200px,
                        rgba(150, 150, 150, 0.05) 202px,
                        transparent 202px,
                        transparent 400px),
                        linear-gradient(105deg, 
                        transparent 0px,
                        transparent 350px,
                        rgba(130, 130, 130, 0.04) 350px,
                        rgba(130, 130, 130, 0.04) 352px,
                        transparent 352px,
                        transparent 700px),
                        linear-gradient(75deg, 
                        transparent 0px,
                        transparent 500px,
                        rgba(140, 140, 140, 0.03) 500px,
                        rgba(140, 140, 140, 0.03) 503px,
                        transparent 503px,
                        transparent 1000px),
                        linear-gradient(45deg, 
                        transparent 0px,
                        transparent 600px,
                        rgba(120, 120, 120, 0.02) 600px,
                        rgba(120, 120, 120, 0.02) 602px,
                        transparent 602px,
                        transparent 1200px);
            pointer-events: none;
            z-index: 105;
            mix-blend-mode: overlay;
            opacity: 0.2;
        }

        .dust-corners {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(ellipse at 0% 0%, rgba(100, 100, 100, 0.15) 0%, transparent 50%),
                        radial-gradient(ellipse at 100% 0%, rgba(100, 100, 100, 0.12) 0%, transparent 50%),
                        radial-gradient(ellipse at 0% 100%, rgba(100, 100, 100, 0.12) 0%, transparent 50%),
                        radial-gradient(ellipse at 100% 100%, rgba(100, 100, 100, 0.15) 0%, transparent 50%),
                        radial-gradient(ellipse at 50% 0%, rgba(80, 80, 80, 0.08) 0%, transparent 40%),
                        radial-gradient(ellipse at 50% 100%, rgba(80, 80, 80, 0.08) 0%, transparent 40%);
            pointer-events: none;
            z-index: 106;
            mix-blend-mode: multiply;
            opacity: 0.35;
        }

        .glass-effect {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: repeating-linear-gradient(0deg, 
                        rgba(255, 255, 255, 0.02) 0px,
                        rgba(255, 255, 255, 0) 2px,
                        rgba(255, 255, 255, 0.01) 2px,
                        rgba(255, 255, 255, 0) 4px),
                        repeating-linear-gradient(90deg, 
                        rgba(255, 255, 255, 0.015) 0px,
                        rgba(255, 255, 255, 0) 3px,
                        rgba(255, 255, 255, 0.008) 3px,
                        rgba(255, 255, 255, 0) 6px);
            pointer-events: none;
            z-index: 107;
            mix-blend-mode: overlay;
            opacity: 0.2;
        }

        #screen::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 70;
            background: radial-gradient(circle at 50% 45%, 
                        rgba(255, 255, 220, 0.25) 0%, 
                        rgba(255, 255, 200, 0.15) 25%,
                        transparent 75%);
            border-radius: 5em 5em 4em 4em;
            pointer-events: none;
            mix-blend-mode: screen;
        }

        #screen::after {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 60;
            opacity: 0.7;
            background: radial-gradient(ellipse at 50% 50%, 
                        transparent 25%, 
                        rgba(0, 0, 0, 0.5) 70%, 
                        rgba(0, 0, 0, 1) 100%);
            pointer-events: none;
            border-radius: 5em 5em 4em 4em;
        }

        #wrapper {
            position: absolute;
            left: 0;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 30;
            transform-origin: 50% 50%;
            transform: scale(1.01);
            animation: pulse 5s linear infinite;
        }

        #wrapper::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 31;
            background: radial-gradient(ellipse at center, rgba(0, 30, 30, 0) 0%, rgba(0, 30, 30, 0.5) 100%);
            pointer-events: none;
        }

        #wrapper::after {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 32;
            opacity: 0.5;
            background: radial-gradient(ellipse at center, rgb(0, 255, 119) 0%, rgba(0, 255, 119, 0) 100%);
            pointer-events: none;
            animation: glow 2s linear infinite;
        }

        #interlace {
            position: absolute;
            left: 0;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 21;
            opacity: 0.25;
            background: linear-gradient(#888 50%, #000 50%);
            background-size: 100% 4px;
            background-repeat: repeat-y;
            pointer-events: none;
        }

        #scanline {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1em;
            opacity: 0.1;
            background: linear-gradient(to bottom, transparent 0%, rgb(255, 250, 250) 50%, rgb(100, 255, 100) 50%, transparent 100%);
            animation: scanline 1.25s linear infinite;
            pointer-events: none;
            z-index: 41;
        }

        #envelope {
            position: absolute;
            left: 2em;
            top: 2em;
            right: 2em;
            bottom: 2em;
            z-index: 40;
            border-radius: 1.5em;
            background: rgba(0, 0, 0, 0.95);
            overflow-y: auto;
            padding: 1.5em;
            color: #33ff33;
            font-family: 'Courier New', monospace;
            font-size: 16px;
            line-height: 1.4;
            scrollbar-width: thin;
            scrollbar-color: #33ff33 #1a1a1a;
            border-left: 3px solid #33ff33;
            box-shadow: inset 0 0 20px rgba(0, 255, 0, 0.1);
        }

        #envelope::-webkit-scrollbar {
            width: 8px;
        }

        #envelope::-webkit-scrollbar-track {
            background: #1a1a1a;
        }

        #envelope::-webkit-scrollbar-thumb {
            background: #33ff33;
            border-radius: 4px;
        }

        .boot-line {
            margin: 0.2em 0;
            opacity: 0;
            white-space: pre-wrap;
            font-family: 'Courier New', monospace;
            color: #33ff33;
            animation: bootFadeIn 0.1s forwards;
        }

        .boot-line:nth-child(1) { animation-delay: 0.1s; }
        .boot-line:nth-child(2) { animation-delay: 0.3s; }
        .boot-line:nth-child(3) { animation-delay: 0.5s; }
        .boot-line:nth-child(4) { animation-delay: 0.7s; }
        .boot-line:nth-child(5) { animation-delay: 0.9s; }
        .boot-line:nth-child(6) { animation-delay: 1.1s; }
        .boot-line:nth-child(7) { animation-delay: 1.3s; }
        .boot-line:nth-child(8) { animation-delay: 1.6s; }
        .boot-line:nth-child(9) { animation-delay: 1.8s; }
        .boot-line:nth-child(10) { animation-delay: 2.0s; }
        .boot-line:nth-child(11) { animation-delay: 2.2s; }
        .boot-line:nth-child(12) { animation-delay: 2.4s; }
        .boot-line:nth-child(13) { animation-delay: 3.0s; }

        .profile-boot .boot-line:nth-child(1) { animation-delay: 0.1s; }
        .profile-boot .boot-line:nth-child(2) { animation-delay: 0.2s; }
        .profile-boot .boot-line:nth-child(3) { animation-delay: 0.4s; }
        .profile-boot .boot-line:nth-child(4) { animation-delay: 0.6s; }
        .profile-boot .boot-line:nth-child(5) { animation-delay: 0.8s; }
        .profile-boot .boot-line:nth-child(6) { animation-delay: 1.0s; }

        @keyframes bootFadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .terminal-row {
            display: flex;
            align-items: center;
            margin: 6px 0;
            flex-wrap: wrap;
        }

        .terminal-prefix {
            color: #33ff33;
            margin-right: 10px;
            white-space: nowrap;
        }

        .terminal-prefix::before {
            content: "user@system:~$ ";
        }

        .terminal-label {
            color: #33ff33;
            margin-right: 8px;
            min-width: 120px;
        }

        .terminal-input {
            position: relative;
            display: inline-block;
            background: transparent;
        }

        .terminal-input::before {
            content: "[ ";
            color: #33ff33;
            position: absolute;
            left: 5px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 1;
            background: transparent;
            pointer-events: none;
        }

        .terminal-input::after {
            content: " ]";
            color: #33ff33;
            position: absolute;
            right: 5px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 1;
            background: transparent;
            pointer-events: none;
        }

        .terminal-input input,
        .terminal-input select,
        .terminal-input textarea {
            width: 320px;
            background: #000 !important;
            border: none !important;
            color: #33ff33 !important;
            font-family: 'Courier New', monospace !important;
            font-size: 16px !important;
            padding: 6px 25px !important;
            margin: 2px 0 !important;
            outline: none !important;
            box-shadow: none !important;
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
        }

        .terminal-input input:focus,
        .terminal-input select:focus,
        .terminal-input textarea:focus {
            background: #000 !important;
            color: #66ff66 !important;
        }

        input:-webkit-autofill,
        input:-webkit-autofill:hover,
        input:-webkit-autofill:focus,
        input:-webkit-autofill:active,
        textarea:-webkit-autofill,
        textarea:-webkit-autofill:hover,
        textarea:-webkit-autofill:focus,
        select:-webkit-autofill,
        select:-webkit-autofill:hover,
        select:-webkit-autofill:focus {
            -webkit-text-fill-color: #33ff33 !important;
            -webkit-box-shadow: 0 0 0px 1000px #000 inset !important;
            box-shadow: 0 0 0px 1000px #000 inset !important;
            background-color: #000 !important;
            background: #000 !important;
            border: none !important;
            transition: background-color 5000s ease-in-out 0s;
        }

        .terminal-input input[type="date"] {
            position: relative;
            color: #33ff33;
            background: #000;
            font-family: 'Courier New', monospace;
            text-transform: uppercase;
        }
        
        .terminal-input input[type="date"]::-webkit-calendar-picker-indicator {
            filter: invert(1);
            opacity: 0.8;
            cursor: pointer;
            background: transparent;
            padding: 4px;
            margin-right: 5px;
        }

        .terminal-input input[type="date"]::-webkit-datetime-edit-text,
        .terminal-input input[type="date"]::-webkit-datetime-edit-month-field,
        .terminal-input input[type="date"]::-webkit-datetime-edit-day-field,
        .terminal-input input[type="date"]::-webkit-datetime-edit-year-field {
            color: #33ff33;
            background: transparent;
        }

        .terminal-input input[type="file"] {
            width: 400px;
            padding: 6px 25px !important;
        }

        .terminal-input input[type="file"]::-webkit-file-upload-button {
            background: #000 !important;
            border: none !important;
            color: #33ff33 !important;
            font-family: 'Courier New', monospace !important;
            font-weight: bold !important;
            cursor: pointer !important;
            margin-right: 10px !important;
            padding: 4px 0 !important;
        }

        .terminal-input input[type="file"]::-webkit-file-upload-button:hover {
            color: #66ff66 !important;
        }

        .radio-group, .checkbox-group {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            width: 500px;
        }

        .radio-group label, .checkbox-group label {
            display: flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            color: #33ff33;
            font-family: 'Courier New', monospace;
        }

        .radio-group label:hover, .checkbox-group label:hover {
            color: #66ff66;
        }

        input[type="radio"], input[type="checkbox"] {
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            width: auto;
            height: auto;
            background: transparent !important;
            border: none !important;
            margin: 0;
            padding: 0;
            font-family: 'Courier New', monospace;
            font-size: 16px;
            color: #33ff33;
        }

        input[type="radio"]::before {
            content: '[ ]';
            color: #33ff33;
            background: transparent;
        }

        input[type="radio"]:checked::before {
            content: '[*]';
            color: #33ff33;
        }

        input[type="checkbox"]::before {
            content: '[ ]';
            color: #33ff33;
        }

        input[type="checkbox"]:checked::before {
            content: '[X]';
            color: #33ff33;
        }

        .terminal-button {
            background: transparent !important;
            border: none !important;
            color: #33ff33 !important;
            font-family: 'Courier New', monospace !important;
            font-size: 16px !important;
            font-weight: bold !important;
            cursor: pointer !important;
            margin-right: 15px !important;
            padding: 6px 0 !important;
            position: relative;
        }

        .terminal-button::before {
            content: "[ ";
            color: #33ff33;
        }

        .terminal-button::after {
            content: " ]";
            color: #33ff33;
        }

        .terminal-button:hover {
            color: #66ff66 !important;
        }

        input, textarea, select {
            caret-color: #33ff33;
        }

        .error-messages {
            border: 2px solid #ff3333;
            padding: 1em;
            margin: 1em 0;
            color: #ff3333;
            background: rgba(255, 51, 51, 0.1);
        }

        .error {
            color: #ff3333;
            margin: 0.3em 0;
            font-weight: bold;
        }

        h1, h2, h3 {
            color: #33ff33;
            margin: 1.2em 0 0.8em 0;
            text-transform: uppercase;
            letter-spacing: 2px;
            border-bottom: 1px dashed #33ff33;
            padding-bottom: 5px;
        }

        h1::before, h2::before, h3::before {
            content: '# ';
            color: #33ff33;
        }

        .status-ok {
            color: #33ff33;
        }

        .status-ok::before {
            content: '[  OK  ] ';
            color: #33ff33;
        }

        .status-wait {
            color: #ffff33;
        }

        .status-wait::before {
            content: '[ WAIT ] ';
            color: #ffff33;
        }

        .progress-bar {
            width: 100%;
            height: 20px;
            border: 2px solid #33ff33;
            margin: 1em 0;
            position: relative;
            overflow: hidden;
        }

        .progress-fill {
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            width: 0%;
            background: #33ff33;
            animation: progress 2s ease-in-out forwards;
        }

        @keyframes progress {
            0% { width: 0%; }
            100% { width: 100%; }
        }

        .user-photo {
            border: 2px solid #33ff33;
            padding: 5px;
            display: inline-block;
            margin: 1em 0;
        }

        .user-photo img {
            max-width: 200px;
            max-height: 200px;
            display: block;
        }

        .user-info {
            margin: 1em 0;
        }

        .user-info p {
            margin: 0.7em 0;
            position: relative;
        }

        .user-info p::before {
            content: '•';
            color: #33ff33;
            margin-right: 10px;
            font-weight: bold;
        }

        .user-info strong {
            color: #33ff33;
            min-width: 150px;
            display: inline-block;
        }

        .hobbies-list, .files-list {
            list-style: none;
            margin: 0.8em 0;
        }

        .hobbies-list li, .files-list li {
            margin: 0.4em 0 0.4em 2em;
            position: relative;
        }

        .hobbies-list li::before, .files-list li::before {
            content: '→';
            color: #33ff33;
            position: absolute;
            left: -1.5em;
        }

        .files-list a {
            color: #33ff33;
            text-decoration: none;
            border-bottom: 1px dotted #33ff33;
        }

        .files-list a:hover {
            border-bottom: 1px solid #33ff33;
        }

        .cursor {
            display: inline-block;
            width: 10px;
            height: 18px;
            background: #33ff33;
            animation: blink 1s step-end infinite;
            margin-left: 5px;
            vertical-align: middle;
        }

        .loading-dots::after {
            content: '...';
            animation: dots 1.5s steps(4, end) infinite;
        }

        @keyframes dots {
            0%, 20% { content: ''; }
            40% { content: '.'; }
            60% { content: '..'; }
            80%, 100% { content: '...'; }
        }

        @keyframes blink {
            0%, 100% { opacity: 1; }
            50% { opacity: 0; }
        }

        @keyframes scanline {
            0% { top: 0; }
            100% { top: 100%; }
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.005); }
            100% { transform: scale(1); }
        }

        @keyframes glow {
            50% { transform: scale(1.2); opacity: 0.8; }
        }

        .hidden {
            display: none;
        }

        .ascii-profile {
            font-family: 'Courier New', monospace;
            font-size: 10px;
            line-height: 0.9;
            color: #33ff33;
            text-align: left;
            margin: 10px 0;
            margin-left: -20px;
            padding-left: 0;
            white-space: pre;
            display: block;
            width: 100%;
            letter-spacing: 0;
            word-spacing: 0;
            text-shadow: 0 0 5px #33ff33;
            position: relative;
            left: -180px;
        }

        .linux-progress {
            font-family: 'Courier New', monospace;
            color: #33ff33;
            font-size: 16px;
            line-height: 1.5;
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 1em 0;
        }

        .progress-text {
            letter-spacing: 2px;
            white-space: pre;
        }
    </style>
</head>
<body>
    <div id="crt">
        <div id="screen">
            <div class="bulge-effect"></div>
            <div class="big-dust-spot"></div>
            <div class="grease-blotch"></div>
            <div class="big-stains"></div>
            <div class="dust-layer"></div>
            <div class="grease-spots"></div>
            <div class="scratches-light"></div>
            <div class="scratches-deep"></div>
            <div class="fingerprints"></div>
            <div class="hairs"></div>
            <div class="dust-corners"></div>
            <div class="glass-effect"></div>
            <div id="wrapper">
                <div id="interlace"></div>
                <div id="scanline"></div>
                <div id="envelope">
                    <?php if ($showForm): ?>
                        <?php if (!$bootComplete): ?>
                            <div class="boot-sequence">
                                <div class="boot-line">TERMINAL REGISTRATION v1.0 - User Module</div>
                                <div class="boot-line">Copyright (c) 2026</div>
                                <div class="boot-line">Loading kernel...</div>
                                <div class="boot-line status-ok">Initializing terminal interface</div>
                                <div class="boot-line status-ok">Mounting filesystems</div>
                                <div class="boot-line status-ok">Starting system services</div>
                                <div class="boot-line status-wait">Loading network configuration</div>
                                <div class="boot-line status-ok">Network ready</div>
                                <div class="boot-line status-ok">Initializing display manager</div>
                                <div class="linux-progress">
                                    <span class="progress-text">[                    ]</span>
                                    <span class="progress-percent">0%</span>
                                </div>
                                <div class="boot-line status-ok">System ready</div>
                                <div class="boot-line">User registration module loaded <span class="loading-dots"></span></div>
                                <div class="boot-line" style="color: #33ff33;">Press any key or click to continue...</div>
                            </div>
                            
                            <script>
                                setTimeout(() => {
                                    document.querySelector('.boot-sequence').style.display = 'none';
                                    document.querySelector('.form-screen').style.display = 'block';
                                }, 5000);
                                
                                document.addEventListener('keydown', function() {
                                    document.querySelector('.boot-sequence').style.display = 'none';
                                    document.querySelector('.form-screen').style.display = 'block';
                                });
                                
                                document.addEventListener('click', function() {
                                    document.querySelector('.boot-sequence').style.display = 'none';
                                    document.querySelector('.form-screen').style.display = 'block';
                                });
                            </script>
                        <?php endif; ?>
                        
                        <div class="form-screen" style="display: <?php echo $bootComplete ? 'block' : 'none'; ?>;">
                            <div class="prompt"></div>
                            <div class="command">> register --interactive</div>
                            <div class="output">
                                <?php if (!empty($errors)): ?>
                                    <div class="error-messages">
                                        <?php foreach ($errors as $error): ?>
                                            <div class="error"><?php echo htmlspecialchars($error); ?></div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <form method="post" enctype="multipart/form-data">
                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">surname:</span>
                                        <div class="terminal-input">
                                            <input type="text" name="surname" value="<?php echo htmlspecialchars($_POST['surname'] ?? ''); ?>" placeholder="required" required>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">name:</span>
                                        <div class="terminal-input">
                                            <input type="text" name="name" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" placeholder="required" required>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">patronymic:</span>
                                        <div class="terminal-input">
                                            <input type="text" name="patronymic" value="<?php echo htmlspecialchars($_POST['patronymic'] ?? ''); ?>" placeholder="required" required>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">birth_date:</span>
                                        <div class="terminal-input">
                                            <input type="date" name="birth_date" value="<?php echo htmlspecialchars($_POST['birth_date'] ?? ''); ?>">
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">gender:</span>
                                        <div class="radio-group">
                                            <label><input type="radio" name="gender" value="male" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'male') ? 'checked' : ''; ?>> MALE</label>
                                            <label><input type="radio" name="gender" value="female" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'female') ? 'checked' : ''; ?>> FEMALE</label>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">group:</span>
                                        <div class="terminal-input">
                                            <select name="group" required>
                                                <option value="">SELECT</option>
                                                <option value="81" <?php echo (isset($_POST['group']) && $_POST['group'] === '81') ? 'selected' : ''; ?>>81</option>
                                                <option value="82" <?php echo (isset($_POST['group']) && $_POST['group'] === '82') ? 'selected' : ''; ?>>82</option>
                                                <option value="83" <?php echo (isset($_POST['group']) && $_POST['group'] === '83') ? 'selected' : ''; ?>>83</option>
                                                <option value="403" <?php echo (isset($_POST['group']) && $_POST['group'] === '403') ? 'selected' : ''; ?>>403</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">country:</span>
                                        <div class="terminal-input">
                                            <select name="country">
                                                <option value="">SELECT</option>
                                                <?php foreach ($countries as $country): ?>
                                                    <option value="<?php echo htmlspecialchars($country); ?>" <?php echo (isset($_POST['country']) && $_POST['country'] === $country) ? 'selected' : ''; ?>><?php echo htmlspecialchars($country); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">address:</span>
                                        <div class="terminal-input">
                                            <input type="text" name="address" value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>" placeholder="street, city, zip">
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">phone:</span>
                                        <div class="terminal-input">
                                            <input type="tel" name="phone" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" placeholder="+7 (999) 999-99-99">
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">email:</span>
                                        <div class="terminal-input">
                                            <input type="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" placeholder="user@example.com">
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">upload_photo:</span>
                                        <div class="terminal-input" style="width: 400px;">
                                            <input type="file" name="photo" accept="image/*" required>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">hobbies:</span>
                                        <div class="checkbox-group">
                                            <?php foreach ($hobbies as $hobby): ?>
                                                <label>
                                                    <input type="checkbox" name="hobbies[]" value="<?php echo htmlspecialchars($hobby); ?>" <?php echo (isset($_POST['hobbies']) && in_array($hobby, $_POST['hobbies'])) ? 'checked' : ''; ?>>
                                                    <?php echo htmlspecialchars($hobby); ?>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">additional_info:</span>
                                        <div class="terminal-input">
                                            <textarea name="additional_info" rows="3" placeholder="additional information..."><?php echo htmlspecialchars($_POST['additional_info'] ?? ''); ?></textarea>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">upload_files:</span>
                                        <div class="terminal-input" style="width: 400px;">
                                            <input type="file" name="additional_files[]" multiple required>
                                        </div>
                                    </div>

                                    <div class="terminal-row">
                                        <span class="terminal-prefix"></span>
                                        <span class="terminal-label">execute:</span>
                                        <button type="submit" class="terminal-button">SUBMIT</button>
                                        <button type="reset" class="terminal-button">RESET</button>
                                    </div>
                                </form>
                            </div>
                            <div class="terminal-line">System ready. Waiting for user input...<span class="cursor"></span></div>
                        </div>

                    <?php else: ?>
                        <div class="boot-sequence profile-boot">
                            <div class="boot-line status-ok">Processing registration data...</div>
                            <div class="boot-line status-ok">Validating information</div>
                            <div class="boot-line status-ok">Creating user profile</div>
                            <div class="boot-line status-ok">Uploading files</div>
                            <div class="linux-progress">
                                <span class="progress-text">[                    ]</span>
                                <span class="progress-percent">0%</span>
                            </div>
                            <div class="boot-line status-ok">Profile created successfully</div>
                        </div>
                        
                        <div style="margin-top: 1em;">
                            <div class="prompt"></div>
                            <div class="command">> view_profile --id=<?php echo rand(1000, 9999); ?></div>
                            <div class="output">
                                <div class="ascii-profile">
                                _   _  ____  _____ ____    ____  ____   ___  _____ ___ _     _____ <br>
                                | | | / ___|| ____|  _ \  |  _ \|  _ \ / _ \|  ___|_ _| |   | ____|<br>
                                | | | \___ \|  _| | |_) | | |_) | |_) | | | | |_   | || |   |  _|  <br>
                                | |_| |___) | |___|  _ <  |  __/|  _ <| |_| |  _|  | || |___| |___ <br>
                                \___/ |____/|_____|_| \_\ |_|   |_| \_\\___/|_|   |___|_____|_____|<br>
                                </div>
                                
                                <?php if (!empty($userData['photo'])): ?>
                                    <div class="user-photo">
                                        <img src="uploads/photos/<?php echo htmlspecialchars($userData['photo']); ?>" alt="PHOTO">
                                    </div>
                                <?php endif; ?>

                                <div class="user-info">
                                    <p><strong>SURNAME:</strong> <?php echo htmlspecialchars($userData['surname']); ?></p>
                                    <p><strong>NAME:</strong> <?php echo htmlspecialchars($userData['name']); ?></p>
                                    <p><strong>PATRONYMIC:</strong> <?php echo htmlspecialchars($userData['patronymic']); ?></p>
                                    
                                    <?php if (!empty($userData['birth_date'])): ?>
                                        <p><strong>BIRTH_DATE:</strong> <?php echo htmlspecialchars($userData['birth_date']); ?></p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($userData['gender'])): ?>
                                        <p><strong>GENDER:</strong> <?php echo $userData['gender'] === 'male' ? 'MALE' : 'FEMALE'; ?></p>
                                    <?php endif; ?>
                                    
                                    <p><strong>GROUP:</strong> <?php echo htmlspecialchars($userData['group']); ?></p>
                                    
                                    <?php if (!empty($userData['country'])): ?>
                                        <p><strong>COUNTRY:</strong> <?php echo htmlspecialchars($userData['country']); ?></p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($userData['address'])): ?>
                                        <p><strong>ADDRESS:</strong> <?php echo htmlspecialchars($userData['address']); ?></p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($userData['phone'])): ?>
                                        <p><strong>PHONE:</strong> <?php echo htmlspecialchars($userData['phone']); ?></p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($userData['email'])): ?>
                                        <p><strong>EMAIL:</strong> <?php echo htmlspecialchars($userData['email']); ?></p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($userData['hobbies'])): ?>
                                        <h2>HOBBIES</h2>
                                        <ul class="hobbies-list">
                                            <?php foreach ($userData['hobbies'] as $hobby): ?>
                                                <li><?php echo htmlspecialchars($hobby); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($userData['additional_info'])): ?>
                                        <h2>ADDITIONAL INFO</h2>
                                        <pre><?php echo htmlspecialchars($userData['additional_info']); ?></pre>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($userData['additional_files'])): ?>
                                        <h2>ATTACHED FILES</h2>
                                        <ul class="files-list">
                                            <?php foreach ($userData['additional_files'] as $file): ?>
                                                <li>
                                                    <a href="uploads/archives/<?php echo htmlspecialchars($file['saved_name']); ?>" target="_blank">
                                                        <?php echo htmlspecialchars($file['original_name']); ?> [<?php echo round($file['size'] / 1024); ?> KB]
                                                    </a>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="prompt"></div>
                            <div class="command"><a href="index.php" style="color: #33ff33; text-decoration: none; border-bottom: 1px dotted #33ff33;">> back</a></div>
                            <div class="terminal-line">Session ended. Type 'back' to return.<span class="cursor"></span></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.querySelector('input[name="phone"]')?.addEventListener('input', function(e) {
            let x = e.target.value.replace(/\D/g, '').match(/(\d{0,1})(\d{0,3})(\d{0,3})(\d{0,2})(\d{0,2})/);
            e.target.value = !x[2] ? x[1] : '+' + x[1] + ' (' + x[2] + ') ' + x[3] + (x[4] ? '-' + x[4] : '') + (x[5] ? '-' + x[5] : '');
        });

        const envelope = document.getElementById('envelope');
        if (envelope) {
            envelope.scrollTop = envelope.scrollHeight;
        }

        function startLinuxProgress() {
            const progressText = document.querySelector('.progress-text');
            const percentSpan = document.querySelector('.progress-percent');
            if (!progressText || !percentSpan) return;
            
            let progress = 0;
            const total = 20;
            
            const interval = setInterval(() => {
                progress += 2;
                if (progress > 100) progress = 100;
                
                const filled = Math.floor(progress / 5);
                const empty = total - filled;
                
                progressText.textContent = '[' + '='.repeat(filled) + ' '.repeat(empty) + ']';
                percentSpan.textContent = progress + '%';
                
                if (progress >= 100) {
                    clearInterval(interval);
                }
            }, 100);
        }

        setTimeout(startLinuxProgress, 500);
    </script>
</body>
</html>