<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Configuración
$maxFileSize = 5 * 1024 * 1024 * 1024; // 5GB
$allowedTypes = [
    'application/octet-stream',
    'application/zip',
    'application/x-rar-compressed',
    'application/x-7z-compressed',
    'application/x-tar',
    'application/gzip',
    'application/x-bzip2'
];
$uploadDir = __DIR__ . '/uploads/';

// Crear directorio de uploads si no existe
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Función para sanitizar nombres de archivo
function sanitizeFileName($filename) {
    $filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $filename);
    return substr($filename, 0, 255);
}

// Función para mensajes de error de subida
function getUploadErrorMessage($errorCode) {
    switch ($errorCode) {
        case UPLOAD_ERR_INI_SIZE:
            return 'El archivo excede el upload_max_filesize de PHP';
        case UPLOAD_ERR_FORM_SIZE:
            return 'El archivo excede el MAX_FILE_SIZE del formulario';
        case UPLOAD_ERR_PARTIAL:
            return 'El archivo solo se subió parcialmente';
        case UPLOAD_ERR_NO_FILE:
            return 'No se subió ningún archivo';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'Falta la carpeta temporal';
        case UPLOAD_ERR_CANT_WRITE:
            return 'No se pudo escribir el archivo en el disco';
        case UPLOAD_ERR_EXTENSION:
            return 'Una extensión de PHP detuvo la subida';
        default:
            return 'Error desconocido al subir el archivo';
    }
}

// Función para formatear bytes
function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

// Verificar si se está subiendo un archivo
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verificar si se excedió post_max_size
    if (empty($_FILES) && empty($_POST) && isset($_SERVER['CONTENT_LENGTH'])) {
        die(json_encode([
            'status' => 'error',
            'message' => "El tamaño del archivo excede el límite (post_max_size: " . ini_get('post_max_size') . ")"
        ]));
    }

    // Verificar si existe el archivo en la solicitud
    if (!isset($_FILES['large_file'])) {
        die(json_encode([
            'status' => 'error',
            'message' => 'No se recibió ningún archivo'
        ]));
    }

    $file = $_FILES['large_file'];
    $fileName = sanitizeFileName(basename($file['name']));
    $fileTmp = $file['tmp_name'];
    $fileSize = $file['size'];
    $fileError = $file['error'];
    $fileType = $file['type'];

    // Verificar errores de subida
    if ($fileError !== UPLOAD_ERR_OK) {
        die(json_encode([
            'status' => 'error',
            'message' => getUploadErrorMessage($fileError)
        ]));
    }

    // Verificar tamaño del archivo
    if ($fileSize > $maxFileSize) {
        die(json_encode([
            'status' => 'error',
            'message' => "El archivo es demasiado grande. Tamaño máximo: " . formatBytes($maxFileSize)
        ]));
    }

    // Verificar tipo de archivo
    if (!in_array($fileType, $allowedTypes) && !in_array('application/octet-stream', $allowedTypes)) {
        die(json_encode([
            'status' => 'error',
            'message' => "Tipo de archivo no permitido: {$fileType}"
        ]));
    }

    // Ruta de destino
    $destination = $uploadDir . $fileName;

    // Configurar para archivos grandes
    set_time_limit(0);
    ini_set('max_execution_time', 0);
    ini_set('memory_limit', '-1');

    // Subir el archivo en trozos
    $chunkSize = 5 * 1024 * 1024; // 5MB por trozo
    $handle = fopen($fileTmp, "rb");
    $fp = fopen($destination, 'wb');

    if ($handle === false || $fp === false) {
        die(json_encode([
            'status' => 'error',
            'message' => 'No se pudo abrir el archivo para lectura/escritura'
        ]));
    }

    // Activar buffer de salida si no está activo
    if (ob_get_level() == 0) {
        ob_start();
    }

    while (!feof($handle)) {
        $buffer = fread($handle, $chunkSize);
        fwrite($fp, $buffer);
        
        // Limpiar el buffer de salida
        ob_flush();
        flush();
    }

    fclose($handle);
    fclose($fp);
    ob_end_flush();

    // Verificar integridad del archivo
    if (file_exists($destination) && filesize($destination) === $fileSize) {
        echo json_encode([
            'status' => 'success',
            'message' => "Archivo subido exitosamente: " . htmlspecialchars($fileName),
            'size' => formatBytes($fileSize),
            'path' => $destination
        ]);
    } else {
        if (file_exists($destination)) {
            @unlink($destination);
        }
        die(json_encode([
            'status' => 'error',
            'message' => 'El archivo no se subió completamente. Intenta nuevamente.'
        ]));
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subir archivos grandes</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 0 auto; padding: 20px; }
        .upload-container { border: 2px dashed #ccc; padding: 20px; text-align: center; margin-top: 20px; }
        .progress-container { margin-top: 20px; display: none; }
        #progressBar { width: 100%; height: 20px; }
        #status { margin-top: 10px; }
    </style>
</head>
<body>
    <h1>Subir archivos grandes (hasta <?php echo formatBytes($maxFileSize); ?>)</h1>
    
    <div class="upload-container">
        <form id="uploadForm" method="post" enctype="multipart/form-data">
            <input type="file" name="large_file" id="largeFileInput" required>
            <input type="hidden" name="MAX_FILE_SIZE" value="<?php echo $maxFileSize; ?>">
            <button type="submit" id="uploadButton">Subir archivo</button>
        </form>
        
        <div class="progress-container" id="progressContainer">
            <progress id="progressBar" value="0" max="100"></progress>
            <div id="status">Preparándose para subir...</div>
        </div>
    </div>
    
    <div id="serverInfo" style="margin-top: 30px; font-size: 0.9em; color: #666;">
        <h3>Configuración del servidor:</h3>
        <ul>
            <li>Límite de subida PHP: <?php echo ini_get('upload_max_filesize'); ?></li>
            <li>Límite POST PHP: <?php echo ini_get('post_max_size'); ?></li>
            <li>Tiempo máximo ejecución: <?php echo ini_get('max_execution_time'); ?> segundos</li>
            <li>Memoria límite: <?php echo ini_get('memory_limit'); ?></li>
        </ul>
    </div>

    <script>
        document.getElementById('uploadForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const fileInput = document.getElementById('largeFileInput');
            const file = fileInput.files[0];
            const maxSize = <?php echo $maxFileSize; ?>;
            
            if (file && file.size > maxSize) {
                alert('El archivo es demasiado grande. Tamaño máximo: <?php echo formatBytes($maxFileSize); ?>');
                return false;
            }
            
            // Mostrar progreso
            document.getElementById('progressContainer').style.display = 'block';
            const progressBar = document.getElementById('progressBar');
            const statusDiv = document.getElementById('status');
            
            const formData = new FormData(this);
            const xhr = new XMLHttpRequest();
            
            xhr.upload.addEventListener('progress', function(e) {
                if (e.lengthComputable) {
                    const percentComplete = (e.loaded / e.total) * 100;
                    progressBar.value = percentComplete;
                    statusDiv.innerHTML = `Subiendo: ${Math.round(percentComplete)}%`;
                }
            }, false);
            
            xhr.addEventListener('load', function(e) {
                try {
                    const response = JSON.parse(e.target.responseText);
                    if (response.status === 'success') {
                        statusDiv.innerHTML = `✅ ${response.message} (${response.size})`;
                        progressBar.value = 100;
                    } else {
                        statusDiv.innerHTML = `❌ Error: ${response.message}`;
                    }
                } catch (err) {
                    statusDiv.innerHTML = `❌ Error al procesar la respuesta del servidor`;
                    console.error(err);
                }
            });
            
            xhr.addEventListener('error', function() {
                statusDiv.innerHTML = '❌ Error en la conexión con el servidor';
            });
            
            xhr.open('POST', '', true);
            xhr.send(formData);
        });
    </script>
</body>
</html>
