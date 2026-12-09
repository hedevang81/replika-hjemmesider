<?php
// Faste links til den version af hver sang, bandet bruger (Spotify, YouTube og YouSee Musik).
// Bruges, når en sang ikke selv har egne links i feltet "Links til den originale indspilning".
// Nøglen er titlen i små bogstaver uden mellemrum og tegn.
if (!defined('RPM')) { http_response_code(404); exit; }
return [
  'åhboogiewoogiewoogie' => [], // Åh Boogie Woogie Woogie – ingen links (tom liste = ingen søgeknapper)
  '9to5' => ['https://open.spotify.com/track/4w3tQBXhn5345eUXDGBWZG', 'https://www.youtube.com/watch?v=UbxUSsFXYo4', 'https://musik.yousee.dk/sang/8563576'], // 9 to 5
  'allrightnow' => ['https://open.spotify.com/track/1gcESexgftSuLuML57Y69q', 'https://www.youtube.com/watch?v=5wiF6b4rxno', 'https://musik.yousee.dk/sang/16967583'], // All Right Now
  'angels' => ['https://open.spotify.com/track/1M2nd8jNUkkwrc1dgBPTJz', 'https://www.youtube.com/watch?v=luwAMFcc2f8', 'https://musik.yousee.dk/sang/206671424'], // Angels
  'badcraziness' => ['https://open.spotify.com/track/7J0or3SaqruGcPxihtqmEq', 'https://www.youtube.com/watch?v=HEe2_wr6TQ4', 'https://musik.yousee.dk/sang/127089605'], // Bad Craziness
  'blitz' => ['https://open.spotify.com/track/2dSK7HZu6mxsb0Lx82CxeY', 'https://www.youtube.com/watch?v=RMLe2w3DbWA', 'https://musik.yousee.dk/sang/217993524'], // Blitz
  'borntobewild' => ['https://open.spotify.com/track/2VPGmrcBw5X4yAu3B8UZNE', 'https://www.youtube.com/watch?v=igvP806798U', 'https://musik.yousee.dk/sang/351855731'], // Born To Be Wild
  'brokenstrings' => ['https://open.spotify.com/track/6jBUP2KCe821yqf1hiBqPR', 'https://www.youtube.com/watch?v=26PAgklYYvo', 'https://musik.yousee.dk/sang/57076099'], // Broken Strings
  'cantstopthefeeling' => ['https://open.spotify.com/track/6JV2JOEocMgcZxYSZelKcc', 'https://www.youtube.com/watch?v=ru0K8uYEZWw', 'https://musik.yousee.dk/sang/166616217'], // Cant Stop the Feeling
  'cantbuymelove' => ['https://open.spotify.com/track/3SdingSsFcZDZAyvcJbgAw', 'https://www.youtube.com/watch?v=srwxJUXPHvE', 'https://musik.yousee.dk/sang/164344836'], // Can’t Buy Me Love
  'countryroads' => ['https://open.spotify.com/track/1QbOvACeYanja5pbnJbAmk', 'https://www.youtube.com/watch?v=1vrEljMfXYo', 'https://musik.yousee.dk/sang/29375741'], // Country Roads
  'crazylittlethingcalledlove' => ['https://open.spotify.com/track/7uON6DWIjXgmLQIfGsWXpV', 'https://www.youtube.com/watch?v=zO6D_BAuYCI', 'https://musik.yousee.dk/sang/397397296'], // Crazy Little Thing Called Love
  'desire' => ['https://open.spotify.com/track/4D01oA1mGouaAT7fubvKRT', 'https://www.youtube.com/watch?v=z8rQ575DWD8', 'https://musik.yousee.dk/sang/3003141'], // Desire
  'detbedstetilmigogminevenner' => ['https://open.spotify.com/track/5Or7qYzXrTvGLtGPdSq0zV', 'https://www.youtube.com/watch?v=gt4A3VIGuac', 'https://musik.yousee.dk/sang/3903324'], // Det Bedste Til Mig Og Mine Venner
  'determigderstårherudeogbankerpå' => ['https://open.spotify.com/track/7CNCYcc5D7ViFS4fsWe3B6', 'https://www.youtube.com/watch?v=sZNd3jn66_M', 'https://musik.yousee.dk/sang/3836530'], // Det Er Mig Der Står Herude Og Banker På
  'dontlookbackinanger' => ['https://open.spotify.com/track/7ppPZa3TRUSGKaks9wH7VT', 'https://www.youtube.com/watch?v=cmpRLQZkTb8', 'https://musik.yousee.dk/sang/2811662'], // Don’t Look Back In Anger
  'easylover' => ['https://open.spotify.com/track/7INi4pMPG4IE0Smx5y4KVf', 'https://www.youtube.com/watch?v=JkRKT6T0QLg', 'https://musik.yousee.dk/sang/269987395'], // Easy Lover
  'englishmaninnewyork' => ['https://open.spotify.com/track/4KFM3A5QF2IMcc6nHsu3Wp', 'https://www.youtube.com/watch?v=d27gTrPPAyk', 'https://musik.yousee.dk/sang/206570475'], // Englishman In New York
  'fascination' => ['https://open.spotify.com/track/5AKQ1JHezaXDmN5SyMSpEr', 'https://www.youtube.com/watch?v=-8UxX5STKL4', 'https://musik.yousee.dk/sang/112374845'], // Fascination
  'feelslikeawoman' => ['https://open.spotify.com/track/6sxptembJVty4sNtcPMAVz', 'https://www.youtube.com/watch?v=ZJL4UGSbeFg', 'https://musik.yousee.dk/sang/195123933'], // Feels Like A Woman
  'footloose' => ['https://open.spotify.com/track/6W2VbtvMrDXm5vYeB7amkO', 'https://www.youtube.com/watch?v=ltrMfT4Qz5Y', 'https://musik.yousee.dk/sang/171459490'], // Footloose
  'getlucky' => ['https://open.spotify.com/track/69kOkLUCkxIZYexIgSG8rq', 'https://www.youtube.com/watch?v=5NV6Rdv1a3I', 'https://musik.yousee.dk/sang/208080661'], // Get Lucky
  'ghostbuster' => ['https://open.spotify.com/track/3m0y8qLoznUYi73SUBP8GI', 'https://www.youtube.com/watch?v=Fe93CLbHjxQ', 'https://musik.yousee.dk/sang/132232684'], // Ghostbuster
  'greasemedley' => ['https://open.spotify.com/track/5lWqTQ099p2d8udF6dC4Og', 'https://www.youtube.com/watch?v=deN_zhTDvGY', 'https://musik.yousee.dk/sang/78924531'], // Grease Medley
  'greatballsoffire' => ['https://open.spotify.com/track/5jw1zzcYFivmuJK52JrnMK', 'https://www.youtube.com/watch?v=0VJ1NuAbEBI', 'https://musik.yousee.dk/sang/179699410'], // Great Balls Of Fire
  'hallelujah' => ['https://open.spotify.com/track/550rQQCGkrTzvp4SfpOPzx', 'https://www.youtube.com/watch?v=LRP8d7hhpoQ', 'https://musik.yousee.dk/sang/182918676'], // Hallelujah
  'heysoulsister' => ['https://open.spotify.com/track/4HlFJV71xXKIGcU3kRyttv', 'https://www.youtube.com/watch?v=kVpv8-5XWOI', 'https://musik.yousee.dk/sang/201256043'], // Hey, Soul Sister
  'highwaytohell' => ['https://open.spotify.com/track/2zYzyRzz6pRmhPzyfMEC8s', 'https://www.youtube.com/watch?v=l482T0yNkeo', 'https://musik.yousee.dk/sang/146936835'], // Highway To Hell
  'hiphurra' => ['https://open.spotify.com/track/5bxUdR1rCwCDAsR5ubSFKr', 'https://www.youtube.com/watch?v=gbYEZPNflFs', 'https://musik.yousee.dk/sang/128328594'], // Hip Hurra
  'hippyhippyshake' => ['https://open.spotify.com/track/3rV13eMQR0G93DEYhpB09B', 'https://www.youtube.com/watch?v=w-DMuIvyJss', 'https://musik.yousee.dk/sang/167514580'], // Hippy Hippy Shake
  'holdtheline' => ['https://open.spotify.com/track/4aVuWgvD0X63hcOCnZtNFA', 'https://www.youtube.com/watch?v=htgr3pvBr-I', 'https://musik.yousee.dk/sang/2900294'], // Hold The Line
  'hvalborg' => ['https://open.spotify.com/track/75zRAyWw30XEwKBNdIjIyv', 'https://www.youtube.com/watch?v=jCPiBWSVBE4', 'https://musik.yousee.dk/sang/106602610'], // Hvalborg
  'hvisdinfargirdiglov' => ['https://open.spotify.com/track/111NSFLqwVMMAcnA5qCpNF', 'https://www.youtube.com/watch?v=GD9STG0aV64', 'https://musik.yousee.dk/sang/109996333'], // Hvis Din Far Gi’r Dig Lov
  'hvorforgårlouisetilbal' => ['https://open.spotify.com/track/7jRnXwhWEoXS2AIzJh5uKa', 'https://www.youtube.com/watch?v=AFq4lSASzwQ', 'https://musik.yousee.dk/sang/114802437'], // Hvorfor Går Louise Til Bal
  'ienlillebåddergynger' => ['https://open.spotify.com/track/6K2tR50ne7WOVb9uMuLsH4', 'https://www.youtube.com/watch?v=UMQwdq857rs', 'https://musik.yousee.dk/sang/114802416'], // I En Lille Båd Der Gynger
  'igotyou' => ['https://open.spotify.com/track/2LZdFnXIXuky0S0Jhdl4Qz', 'https://www.youtube.com/watch?v=pTdihu-mp90', 'https://musik.yousee.dk/sang/195705231'], // I Got You
  'istillhaventfoundwhatimlookingfor' => ['https://open.spotify.com/track/6wpGqhRvJGNNXwWlPmkMyO', 'https://www.youtube.com/watch?v=e3-5YC_oHjE', 'https://musik.yousee.dk/sang/177799223'], // I Still Haven’t Found What I’m Looking For
  'iwannadancewithsomebody' => ['https://open.spotify.com/track/2tUBqZG2AbRi7Q0BIrVrEj', 'https://www.youtube.com/watch?v=eH3giaIzONA', 'https://musik.yousee.dk/sang/12326534'], // I Wanna Dance With Somebody
  'imabeliever' => ['https://open.spotify.com/track/0C9jZPUv4SuaXkuEQw6L40', 'https://www.youtube.com/watch?v=0mYBSayCsH0', 'https://musik.yousee.dk/sang/953242'], // I’m A Believer
  'jegtagerimod' => ['https://open.spotify.com/track/3ABPCj8NrecPbVbKiL7rpI', 'https://www.youtube.com/watch?v=zgpNAWKWKUU', 'https://musik.yousee.dk/sang/88924219'], // Jeg Tager Imod
  'jegvillalysetbrænde' => ['https://open.spotify.com/track/1rRcFwE1ydO2Y5jSmk1UIs', 'https://www.youtube.com/watch?v=uy-x2fDKznk', 'https://musik.yousee.dk/sang/48564557'], // Jeg Vil La’ Lyset Brænde
  'johnnybgoode' => ['https://open.spotify.com/track/2QfiRTz5Yc8DdShCxG1tB2', 'https://www.youtube.com/watch?v=Y-9Y4CCIWnM', 'https://musik.yousee.dk/sang/215803149'], // Johnny B Goode
  'jump' => ['https://open.spotify.com/track/6Fba9RZtC6vTY814JToDtP', 'https://www.youtube.com/watch?v=SwYN7mTi6HM', 'https://musik.yousee.dk/sang/33519704'], // Jump
  'kissme' => ['https://open.spotify.com/track/754kgU5rWscRTfvlsuEwFp', 'https://www.youtube.com/watch?v=Jnq9wPDoDKg', 'https://musik.yousee.dk/sang/165540537'], // Kiss Me
  'letmeentertainyou' => ['https://open.spotify.com/track/0SLtqCrXBRrnkxSOMA3X4W', 'https://www.youtube.com/watch?v=ymPu2PdLW3I', 'https://musik.yousee.dk/sang/202095221'], // Let Me Entertain You
  'maryjaneslastdance' => ['https://open.spotify.com/track/3dmqIB2Qxe2XZobw9gXxJ6', 'https://www.youtube.com/watch?v=aowSGxim_O8', 'https://musik.yousee.dk/sang/363919827'], // Mary Jane’s Last Dance
  'merrychristmaseveryone' => ['https://open.spotify.com/track/2TE4xW3ImvpltVU0cPcKUn', 'https://www.youtube.com/watch?v=N-PyWfVkjZc', 'https://musik.yousee.dk/sang/232574164'], // Merry Christmas Everyone
  'migogmolly' => ['https://open.spotify.com/track/2uuqC6AWha1hTU34e6zahP', 'https://www.youtube.com/watch?v=ZnqcDtYax5k', 'https://musik.yousee.dk/sang/128290494'], // Mig og Molly
  'murderonthedancefloor' => ['https://open.spotify.com/track/4tKGFmENO69tZR9ahgZu48', 'https://www.youtube.com/watch?v=hAx6mYeC6pY', 'https://musik.yousee.dk/sang/270342030'], // Murder On The Dancefloor
  'mustangsally' => ['https://open.spotify.com/track/1XlCCgKKrQQfXaDyv4GrZe', 'https://www.youtube.com/watch?v=w6iSeCTiU88', 'https://musik.yousee.dk/sang/946431'], // Mustang Sally
  'needyounow' => ['https://open.spotify.com/track/7GAaTpSoTWUTbP2Yxlt4Hd', 'https://www.youtube.com/watch?v=eM213aMKTHg', 'https://musik.yousee.dk/sang/83329989'], // Need You Now
  'one' => ['https://open.spotify.com/track/3G69vJMWsX6ZohTykad2AU', 'https://www.youtube.com/watch?v=ftjEcrrf7r0', 'https://musik.yousee.dk/sang/944718'], // One
  'overmyshoulder' => ['https://open.spotify.com/track/6DKM07xOL59GExqNgE8LFM', 'https://www.youtube.com/watch?v=H7m1PO7wvYM', 'https://musik.yousee.dk/sang/310631881'], // Over My Shoulder
  'ownerofalonelyheart' => ['https://open.spotify.com/track/0GTK6TesV108Jj5D3MHsYb', 'https://www.youtube.com/watch?v=SVOuYquXuuc', 'https://musik.yousee.dk/sang/6447754'], // Owner of a Lonely Heart
  'playthatfunkymusic' => ['https://open.spotify.com/track/5uuJruktM9fMdN9Va0DUMl', 'https://www.youtube.com/watch?v=BHcYFxU4fMo', 'https://musik.yousee.dk/sang/291898'], // Play That Funky Music
  'proudmary' => ['https://open.spotify.com/track/4ppxp8rJB8eOhM9TFm6dK2', 'https://www.youtube.com/watch?v=Gciy9oG5678', 'https://musik.yousee.dk/sang/204236358'], // Proud Mary
  'rabalderstræde' => ['https://open.spotify.com/track/55xW8Cmahhwz0z9MBRWtXV', 'https://www.youtube.com/watch?v=-KCAu7URMPA', 'https://musik.yousee.dk/sang/3903973'], // Rabalderstræde
  'runtoyou' => ['https://open.spotify.com/track/2RWFncSWZEhSRRifqiDNVV', 'https://www.youtube.com/watch?v=nCBASt507WA', 'https://musik.yousee.dk/sang/147635361'], // Run To You
  'santaclausiscomingtotown' => ['https://open.spotify.com/track/1f2lkuLldqRzvaFjJdjGXX', 'https://www.youtube.com/watch?v=OsyxFkYZ-aU', 'https://musik.yousee.dk/sang/347047006'], // Santa Claus Is Coming to Town (Mariah Carey)
  'saysomething' => ['https://open.spotify.com/track/6Vc5wAMmXdKIAM7WUoEb7N', 'https://www.youtube.com/watch?v=-2U0Ivkn2Ds', 'https://musik.yousee.dk/sang/127321734'], // Say Something
  'september' => ['https://open.spotify.com/track/2grjqo0Frpf2okIBiifQKs', 'https://www.youtube.com/watch?v=Gs069dndIYk', 'https://musik.yousee.dk/sang/188979830'], // September
  'sevennationarmy' => ['https://open.spotify.com/track/3dPQuX8Gs42Y7b454ybpMR', 'https://www.youtube.com/watch?v=0J2QdDbelmY', 'https://musik.yousee.dk/sang/230616963'], // Seven Nation Army
  'shallow' => ['https://open.spotify.com/track/2VxeLyX666F8uXCJ0dZF8B', 'https://www.youtube.com/watch?v=bo_efYhYU2A', 'https://musik.yousee.dk/sang/199622120'], // Shallow
  'stormand' => ['https://open.spotify.com/track/0BGEImCBesJKIm5kZ0fOkH', 'https://www.youtube.com/watch?v=HfmWPfqyYyY', 'https://musik.yousee.dk/sang/245395382'], // Stor Mand
  'strong' => ['https://open.spotify.com/track/5IvhE3L0nR3dxrrmRLHdpp', 'https://www.youtube.com/watch?v=5-X91IstwqA', 'https://musik.yousee.dk/sang/206733602'], // Strong
  'stuckinthemiddlewithyou' => ['https://open.spotify.com/track/3Vby4nGmtbDo7HDJamOWkT', 'https://www.youtube.com/watch?v=aeC0-PO2BVw', 'https://musik.yousee.dk/sang/87358720'], // Stuck In The Middle With You
  'stuckwithyou' => ['https://open.spotify.com/track/2cFl7utlqyZjCXN1G5nRvA', 'https://www.youtube.com/watch?v=J08ZwySCoJ8', 'https://musik.yousee.dk/sang/205796719'], // Stuck With You
  'stårpåenalpetop' => ['https://open.spotify.com/track/09SFi8yLjBZvCAxnPxfk54', 'https://www.youtube.com/watch?v=bgurSo_qvI4', 'https://musik.yousee.dk/sang/126591344'], // Står På En Alpetop
  'støvledans' => ['https://open.spotify.com/track/5Y8wB4CBFypyMphmov7giM', 'https://www.youtube.com/watch?v=m7CNjRbz8PU', 'https://musik.yousee.dk/sang/171526777'], // Støvledans
  'superstition' => ['https://open.spotify.com/track/4N0TP4Rmj6QQezWV88ARNJ', 'https://www.youtube.com/watch?v=ftdZ363R9kQ', 'https://musik.yousee.dk/sang/3009047'], // Superstition
  'sweetcaroline' => ['https://open.spotify.com/track/62AuGbAkt8Ox2IrFFb8GKV', 'https://www.youtube.com/watch?v=4F_RCWVoL4s', 'https://musik.yousee.dk/sang/194448342'], // Sweet Caroline
  'sweethomechicago' => ['https://open.spotify.com/track/1OJO3vsGqwbIQuLPGeY2Sb', 'https://www.youtube.com/watch?v=euJ22UqLD5Y', 'https://musik.yousee.dk/sang/97011958'], // Sweet Home Chicago
  'sålængejeglever' => ['https://open.spotify.com/track/6c1kzTI5n0qskewueIsvtJ', 'https://www.youtube.com/watch?v=JOeZszFS04c', 'https://musik.yousee.dk/sang/148276288'], // Så Længe Jeg Lever
  'sådannogensomos' => ['https://open.spotify.com/track/4JVzugKZLHSNeyHJaeeVn5', 'https://www.youtube.com/watch?v=TZbVkcn6Sbc', 'https://musik.yousee.dk/sang/3923394'], // Sådan Nogen Som Os
  'takeiteasy' => ['https://open.spotify.com/track/4yugZvBYaoREkJKtbG08Qr', 'https://www.youtube.com/watch?v=5igDtWadYms', 'https://musik.yousee.dk/sang/123341040'], // Take It Easy
  'takeonme' => ['https://open.spotify.com/track/2WfaOiMkCvy7F5fcp2zZ8L', 'https://www.youtube.com/watch?v=djV11Xbc914', 'https://musik.yousee.dk/sang/85675677'], // Take On Me
  'thepoweroflove' => ['https://open.spotify.com/track/2olVm1lHicpveMAo4AUDRB', 'https://www.youtube.com/watch?v=wBl2QGAIx1s', 'https://musik.yousee.dk/sang/205796717'], // The Power Of Love
  'tuttifrutti' => ['https://open.spotify.com/track/2iXcvnD3d1gfLBum0cE5Eg', 'https://www.youtube.com/watch?v=eQ-U2kGDHSI', 'https://musik.yousee.dk/sang/6756109'], // Tutti Frutti
  'uptownfunk' => ['https://open.spotify.com/track/32OlwWuMpZ6b0aN2RZOeMS', 'https://www.youtube.com/watch?v=OPf0YbXqDm0', 'https://musik.yousee.dk/sang/149720324'], // Uptown Funk
  'vltj' => ['https://open.spotify.com/track/7FQffZ0C0U5DimUivFRcZG', 'https://www.youtube.com/watch?v=H_fqrcyG_8s', 'https://musik.yousee.dk/sang/110525712'], // VLTJ
  'videovideo' => ['https://open.spotify.com/track/3DVLhTPAXbi5n2Cw0QuHfp', 'https://www.youtube.com/watch?v=-ai23uyeoPU', 'https://musik.yousee.dk/sang/125626759'], // Video Video
  'vimmersvej' => ['https://open.spotify.com/track/7Ecm9y8t8t8qpLqaDBVinG', 'https://www.youtube.com/watch?v=nRlVZ0uPkqA', 'https://musik.yousee.dk/sang/214423306'], // Vimmersvej
  'volvob18210' => ['https://open.spotify.com/track/3qA3H1f9PTRYxGVdSf0Mxf', 'https://www.youtube.com/watch?v=0CqVMQSXYrU', 'https://musik.yousee.dk/sang/111957614'], // Volvo B18 210
  'vågnerinatten' => ['https://open.spotify.com/track/16pM9AtT4nRc7f7mjXCIS4', 'https://www.youtube.com/watch?v=rO39Z-9wN5A', 'https://musik.yousee.dk/sang/201074428'], // Vågner i Natten
  'wakemeup' => ['https://open.spotify.com/track/0nrRP2bk19rLc0orkWPQk2', 'https://www.youtube.com/watch?v=IcrbM1l_BoI', 'https://musik.yousee.dk/sang/125828144'], // Wake Me Up
  'whenyouregone' => ['https://open.spotify.com/track/7p9dd71JR2ucoAuO1Sy0VZ', 'https://www.youtube.com/watch?v=_W2jONIjrM0', 'https://musik.yousee.dk/sang/3005567'], // When You’re Gone
  'wickedgame' => ['https://open.spotify.com/track/2y42xAsl6dfMeVXQgOYsUw', 'https://www.youtube.com/watch?v=jd-qI62gNJM', 'https://musik.yousee.dk/sang/2855635'], // Wicked Game
  'wonderwall' => ['https://open.spotify.com/track/1qPbGZqppFwLwcBC1JQ6Vr', 'https://www.youtube.com/watch?v=bx1Bh8ZvH84', 'https://musik.yousee.dk/sang/2811661'], // Wonderwall
  'youcanthurrylove' => ['https://open.spotify.com/track/4YwbSZaYeYja8Umyt222Qf', 'https://www.youtube.com/watch?v=C9IwBJYTwQ0', 'https://musik.yousee.dk/sang/164048164'], // You Can’t Hurry Love
  'ødeø' => ['https://open.spotify.com/track/38dUmnbyUHgflv5E8JgutG', 'https://www.youtube.com/watch?v=iosIF6_3XSY', 'https://musik.yousee.dk/sang/193504988'], // Øde Ø
];
