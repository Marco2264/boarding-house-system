<?php
require_once __DIR__.'/../includes/booking_acceptance.php';
requireLogin();
postGuard();
$id=validId($_POST['booking_id'] ?? null);
try {
    if (inputText('action')==='accept') {
        acceptBooking($pdo,$id);
        setFlash('success','Booking accepted. The requested room has been assigned.');
    } elseif (inputText('action')==='reject') {
        rejectBooking($pdo,$id);
        setFlash('success','Booking rejected.');
    } else throw new RuntimeException('Invalid booking action.');
    redirect('index.php');
} catch(Throwable $error) {
    setFlash('error',friendlyError($error));
    redirect($id ? 'view.php?id='.$id.'#booking-actions' : 'index.php');
}
