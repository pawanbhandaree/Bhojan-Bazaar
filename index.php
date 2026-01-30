<!DOCTYPE html>
<html lang="ne">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Bhojan Bazaar | स्वादिष्ट खाना अनलाइन अर्डर गर्नुहोस्</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
  <style>
    html { scroll-behavior: smooth; }
    body { font-family: 'Poppins', sans-serif; }
    .hero-bg {
      background: linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.4)),
                  url('https://images.unsplash.com/photo-1555396273-367ea4eb4db5?ixlib=rb-4.0.3&auto=format&fit=crop&w=1920&q=80');
      background-size: cover;
      background-position: center;
      background-attachment: fixed;
    }
    .menu-card:hover {
      transform: translateY(-10px);
      box-shadow: 0 20px 40px rgba(0,0,0,0.1);
    }
    .fade-in {
      animation: fadeIn 1s ease-in-out;
    }
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .btn-glow:hover {
      box-shadow: 0 0 20px rgba(59, 130, 246, 0.5);
    }
  </style>
</head>
<body class="bg-gray-50 text-gray-900">

  <!-- Navbar -->
  <header class="fixed top-0 left-0 w-full bg-white/90 backdrop-blur-lg shadow-lg z-50 fade-in">
    <div class="max-w-7xl mx-auto flex justify-between items-center px-6 py-4">
      <h1 class="text-2xl md:text-3xl font-bold text-blue-700">
        🍽️ Bhojan <span class="text-gray-900">Bazaar</span>
      </h1>
      <nav class="hidden md:flex space-x-8 font-medium text-gray-700">
        <a href="#home" class="hover:text-blue-700 transition duration-300">Home</a>
        <a href="#about" class="hover:text-blue-700 transition duration-300">About</a>
        <a href="#menu" class="hover:text-blue-700 transition duration-300">Menu</a>
        <a href="#contact" class="hover:text-blue-700 transition duration-300">Contact</a>
      </nav>
      <div class="flex items-center space-x-4">
        <a href="register.php" class="bg-blue-700 text-white px-5 py-2 rounded-lg font-semibold hover:bg-blue-800 transition duration-300 btn-glow">Register</a>
        <button class="md:hidden text-gray-700" onclick="toggleMenu()">
          <i class="fas fa-bars"></i>
          
        </button>
      
        
        <a href="login.php" class="bg-blue-700 text-white px-5 py-2 rounded-lg font-semibold hover:bg-blue-800 transition duration-300 btn-glow">Login</a>
        <button class="md:hidden text-gray-700" onclick="toggleMenu()">
          <i class="fas fa-bars"></i>
          
        </button>
      </div>
    </div>
    <!-- Mobile Menu -->
    <div id="mobile-menu" class="md:hidden bg-white shadow-lg hidden">
      <nav class="flex flex-col space-y-4 px-6 py-4">
        <a href="#home" class="hover:text-blue-700 transition duration-300">Home</a>
        <a href="#about" class="hover:text-blue-700 transition duration-300">About</a>
        <a href="#menu" class="hover:text-blue-700 transition duration-300">Menu</a>
        <a href="#contact" class="hover:text-blue-700 transition duration-300">Contact</a>
      </nav>
    </div>
  </header>

  <!-- Hero Section -->
  <section id="home" class="hero-bg h-screen flex flex-col items-center justify-center text-center px-4 relative fade-in">
    <div class="max-w-4xl">
      <h1 class="text-white text-5xl md:text-7xl font-extrabold mb-6 leading-tight drop-shadow-2xl">
        स्वादिष्ट खाना, अब तपाईँको ढोकामा!
      </h1>
      <p class="text-white text-xl md:text-2xl mb-8 drop-shadow-lg">
        हाम्रो अनलाइन प्लेटफर्मबाट आफ्नो मनपर्ने परिकार अर्डर गर्नुहोस् र घरमै आनन्द लिनुहोस्।
      </p>
<a href="javascript:void(0);" 
   onclick="scrollToMenu()" 
   class="bg-gradient-to-r from-blue-600 to-blue-800 text-white px-8 py-4 rounded-xl text-lg font-bold shadow-lg hover:from-blue-700 hover:to-blue-900 hover:scale-105 transform transition duration-300 btn-glow">
 मेनु हेर्नुहोस् <i class="fas fa-arrow-down ml-2"></i>
</a>
    </div>
    <!-- Bottom wave -->
    <svg class="absolute bottom-0 left-0 w-full" viewBox="0 0 1440 320">
      <path fill="#f9fafb" fill-opacity="1" d="M0,128L40,133.3C80,139,160,149,240,160C320,171,400,181,480,186.7C560,192,640,192,720,176C800,160,880,128,960,106.7C1040,85,1120,75,1200,96C1280,117,1360,171,1400,197.3L1440,224V320H0Z"></path>
    </svg>
  </section>

  <!-- About Section -->
  <section id="about" class="py-20 bg-white text-center fade-in">
    <div class="max-w-5xl mx-auto px-6">
      <h2 class="text-4xl font-bold text-blue-700 mb-6">हामी को हौं?</h2>
      <p class="text-gray-600 text-lg leading-relaxed mb-8">
        Bhojan Bazaar एक अनलाइन रेस्टुरेन्ट प्लेटफर्म हो जसले तपाईंलाई घरमै उत्कृष्ट परिकारहरू पुर्‍याउँछ।  
        हाम्रो उद्देश्य छिटो डेलिभरी, गुणस्तरीय खाना र ग्राहकमैत्री अनुभव प्रदान गर्नु हो।
      </p>
      <div class="grid md:grid-cols-3 gap-8">
        <div class="p-6 bg-gray-50 rounded-lg">
          <i class="fas fa-utensils text-4xl text-blue-700 mb-4"></i>
          <h3 class="text-xl font-semibold mb-2">स्वादिष्ट परिकारहरू</h3>
          <p class="text-gray-600">ताजा सामग्रीबाट तयार पारिएका परिकारहरू।</p>
        </div>
        <div class="p-6 bg-gray-50 rounded-lg">
          <i class="fas fa-truck text-4xl text-blue-700 mb-4"></i>
          <h3 class="text-xl font-semibold mb-2">छिटो डेलिभरी</h3>
          <p class="text-gray-600">तपाईँको अर्डरलाई समयमै पुर्‍याउने हाम्रो प्रतिबद्धता।</p>
        </div>
        <div class="p-6 bg-gray-50 rounded-lg">
          <i class="fas fa-heart text-4xl text-blue-700 mb-4"></i>
          <h3 class="text-xl font-semibold mb-2">ग्राहक सन्तुष्टि</h3>
          <p class="text-gray-600">तपाईँको खुशी हाम्रो प्राथमिकता हो।</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Menu Section -->
  <section id="menu" class="py-24 bg-gray-50 text-center fade-in">
    <div class="max-w-6xl mx-auto px-6">
      <h2 class="text-4xl font-extrabold text-blue-800 mb-12">हाम्रा विशेष परिकारहरू</h2>
      <div class="grid md:grid-cols-3 gap-10">
        
        <!-- Nepali -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden menu-card transition duration-300">
          <img src="https://images.unsplash.com/photo-1585937421612-70a008356fbe?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="Nepali Food" class="w-full h-64 object-cover">
          <div class="p-6">
            <h3 class="text-2xl font-semibold mb-2">नेपाली खाना सेट</h3>
            <p class="text-gray-600 mb-4">ताजा सामग्री र पारम्परिक स्वादको सुगन्धित संयोजन।</p>
            <p class="text-blue-700 font-bold text-lg mb-4">रु. ५५०</p>
            <button class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition duration-300 btn-glow">Order Now</button>
          </div>
        </div>

        <!-- Indian -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden menu-card transition duration-300">
          <img src="images/india food.jpeg" alt="Indian Food" class="w-full h-64 object-cover">
          <div class="p-6">
            <h3 class="text-2xl font-semibold mb-2">भारतीय करी</h3>
            <p class="text-gray-600 mb-4">मसलेदार र स्वादिलो करी जसले मुखमा पानी ल्याउँछ।</p>
            <p class="text-blue-700 font-bold text-lg mb-4">रु. ४५०</p>
            <button class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition duration-300 btn-glow">Order Now</button>
          </div>
        </div>

        <!-- Chinese -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden menu-card transition duration-300">
          <img src="images/chinese food.jpeg" alt="Chinese Food" class="w-full h-64 object-cover">
          <div class="p-6">
            <h3 class="text-2xl font-semibold mb-2">चाइनिज नुडल्स</h3>
            <p class="text-gray-600 mb-4">हल्का तर स्वादिलो चाइनिज परिकार जुन सबैलाई मनपर्छ।</p>
            <p class="text-blue-700 font-bold text-lg mb-4">रु. ४००</p>
            <button class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition duration-300 btn-glow">Order Now</button>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Testimonials Section -->
  <section class="py-20 bg-white text-center fade-in">
    <div class="max-w-6xl mx-auto px-6">
      <h2 class="text-4xl font-bold text-blue-700 mb-12">ग्राहकहरूको प्रतिक्रिया</h2>
      <div class="grid md:grid-cols-2 gap-8">
        <div class="bg-gray-50 p-6 rounded-lg shadow-lg">
          <p class="text-gray-600 italic mb-4">"Bhojan Bazaar को खाना अत्यन्तै स्वादिलो थियो! डेलिभरी पनि समयमै भयो।"</p>
          <p class="font-semibold">- रामबहादुर थापा</p>
        </div>
        <div class="bg-gray-50 p-6 rounded-lg shadow-lg">
          <p class="text-gray-600 italic mb-4">"उत्कृष्ट सेवा र गुणस्तरीय खाना। निश्चित रूपमा फेरि अर्डर गर्नेछु।"</p>
          <p class="font-semibold">- सीता देवी</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Contact Section -->
  <section id="contact" class="py-24 bg-gradient-to-r from-blue-800 to-blue-600 text-white text-center relative fade-in">
    <div class="max-w-4xl mx-auto px-6">
      <h2 class="text-4xl font-bold mb-6">हामीलाई सम्पर्क गर्नुहोस्</h2>
      <p class="text-lg mb-8">कुनै प्रश्न, सुझाव वा पार्टनरशिपका लागि हामी सधैं तयार छौं।</p>
      <div class="flex flex-col md:flex-row justify-center items-center space-y-4 md:space-y-0 md:space-x-4">
        <a href="mailto:info@bhojanbazaar.com" class="bg-white text-blue-700 px-8 py-3 font-bold rounded-lg shadow-lg hover:bg-gray-100 transition duration-300 btn-glow">
          <i class="fas fa-envelope mr-2"></i>Email Us
        </a>
        <a href="tel:+977-1234567890" class="bg-white text-blue-700 px-8 py-3 font-bold rounded-lg shadow-lg hover:bg-gray-100 transition duration-300 btn-glow">
          <i class="fas fa-phone mr-2"></i>Call Us
        </a>
      </div>
    </div>
    <svg class="absolute bottom-0 left-0 w-full" viewBox="0 0 1440 320">
      <path fill="#fff" fill-opacity="1" d="M0,128L48,160C96,192,192,256,288,266.7C384,277,480,235,576,202.7C672,171,768,149,864,144C960,139,1056,149,1152,176C1248,203,1344,245,1392,266.7L1440,288V320H0Z"></path>
    </svg>
  </section>

  <!-- Footer -->
  <footer class="bg-gray-900 text-gray-300 py-10">
    <div class="max-w-6xl mx-auto px-6 grid md:grid-cols-3 gap-8">
      <div>
        <h3 class="text-2xl font-bold mb-3 text-white">Bhojan Bazaar</h3>
        <p>Order your favorite food online anytime, anywhere.</p>
      </div>
      <div>
        <h4 class="text-xl font-semibold mb-3 text-white">Quick Links</h4>
        <ul class="space-y-2">
          <li><a href="#home" class="hover:text-blue-400 transition duration-300">Home</a></li>
          <li><a href="#menu" class="hover:text-blue-400 transition duration-300">Menu</a></li>
          <li><a href="#contact" class="hover:text-blue-400 transition duration-300">Contact</a></li>
        </ul>
      </div>
      <div>
        <h4 class="text-xl font-semibold mb-3 text-white">Follow Us</h4>
        <div class="flex space-x-4 text-2xl">
          <a href="#" class="hover:text-blue-400 transition duration-300"><i class="fab fa-facebook"></i></a>
          <a href="#" class="hover:text-blue-400 transition duration-300"><i class="fab fa-instagram"></i></a>
          <a href="#" class="hover:text-blue-400 transition duration-300"><i class="fab fa-twitter"></i></a>
        </div>
      </div>
    </div>
    <div class="text-center mt-8 text-sm text-gray-500">
      © 2025 Bhojan Bazaar. All Rights Reserved.
    </div>
  </footer>

  <script>
    function toggleMenu() {
      const menu = document.getElementById('mobile-menu');
      menu.classList.toggle('hidden');
    }

    // Simple fade-in animation on scroll
    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.classList.add('fade-in');
        }
      });
    });

    document.querySelectorAll('.fade-in').forEach(el => observer.observe(el));

    function scrollToMenu() {
        const menuSection = document.getElementById('menu');
        if (menuSection) {
            // This is the command that makes the page scroll smoothly
            menuSection.scrollIntoView({
                behavior: 'smooth' 
            });
        }
    }
  </script>
</body>
</html>
