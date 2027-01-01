<?php

/**
 * Companies named in the articles: US code | English name | Chinese names | names already written in English.
 * Codes were checked against the Nasdaq Trader symbol files on 2026-12-31; no code = not listed in the US.
 *
 * A name can carry guards: 高通/胀缩/ = not when followed by 胀 or 缩; 安进//平西 = not when 平 or 西 comes before.
 * ~ in front = an everyday word too, so only when 公司, 集团 or the English name follows it.
 * Which names need the sentence read as well (苹果, 亚马逊, 联想 …) is in COMPANY_SENSE, company_names.php.
 * A second code after a slash is accepted in old text, the first one is shown.
 */
return <<<'LIST'
NVDA|Nvidia|英伟达,辉达|
AAPL|Apple|苹果|
MSFT|Microsoft|微软/件/|
GOOGL/GOOG|Google|谷歌,字母表公司|Alphabet
AMZN|Amazon|亚马逊|
META|Meta|脸书|Meta Platforms,Meta
TSLA|Tesla|特斯拉|
AVGO|Broadcom|博通/集/广|
MRVL|Marvell|美满电子科技,美满电子,迈威尔科技,迈威尔|
TSM|TSMC|台积电,台湾积体电路制造,台湾积体电路|
AMD|AMD|超威半导体,超微半导体|
INTC|Intel|英特尔|
QCOM|Qualcomm|高通/胀缩货量过膨行关报话车/普提升走新|
MU|Micron|美光科技,美光//完华优精|
ASML|ASML|阿斯麦,艾司摩尔|
ARM|Arm|安谋|Arm Holdings
AMAT|Applied Materials|应用材料/学科/该新可|
LRCX|Lam Research|泛林集团,泛林半导体,拉姆研究,泛林|
KLAC|KLA|科磊,科天半导体|
TXN|Texas Instruments|德州仪器|
ADI|Analog Devices|亚德诺半导体,亚德诺,模拟器件公司|
NXPI|NXP|恩智浦半导体,恩智浦|
ON|onsemi|安森美半导体,安森美|
MCHP|Microchip|微芯科技|
GFS|GlobalFoundries|格罗方德,格芯|
STM|STMicroelectronics|意法半导体|
TER|Teradyne|泰瑞达|
SNPS|Synopsys|新思科技|
CDNS|Cadence|铿腾电子,楷登电子|
SMCI|Super Micro Computer|超微电脑,美超微电脑,美超微|Supermicro
DELL|Dell|戴尔科技,戴尔|
HPQ|HP|惠普/尔及通遍惠/普实优|
HPE|Hewlett Packard Enterprise|慧与科技,惠普企业|
CSCO|Cisco|思科/学/新西意|
ORCL|Oracle|甲骨文/字|
IBM|IBM|国际商业机器,国际商用机器|
CRM|Salesforce|赛富时|Salesforce
ADBE|Adobe|奥多比|Adobe
NOW|ServiceNow|现时服务|ServiceNow
INTU|Intuit|财捷集团,财捷|Intuit
PLTR|Palantir|帕兰提尔,帕兰蒂尔|Palantir Technologies,Palantir
SNOW|Snowflake|雪花公司|Snowflake
CRWD|CrowdStrike||CrowdStrike
PANW|Palo Alto Networks|派拓网络,帕洛阿尔托网络|Palo Alto Networks
FTNT|Fortinet|飞塔公司,飞塔|Fortinet
ZS|Zscaler||Zscaler
S|SentinelOne|哨兵一号|SentinelOne
NET|Cloudflare||Cloudflare
DDOG|Datadog||Datadog
MDB|MongoDB||MongoDB
SHOP|Shopify||Shopify
TWLO|Twilio||Twilio
OKTA|Okta||Okta
WDAY|Workday||Workday
TEAM|Atlassian||Atlassian
ZM|Zoom|~Zoom视频通讯|Zoom Communications
DOCU|DocuSign||DocuSign
U|Unity||Unity Software
RBLX|Roblox|罗布乐思|Roblox
|Electronic Arts|艺电|
TTWO|Take-Two|~Take-Two互动|Take-Two Interactive
NFLX|Netflix|奈飞,网飞,奈飞公司|Netflix
DIS|Disney|华特迪士尼,迪士尼/乐度|
CMCSA|Comcast|康卡斯特|
|Warner Bros. Discovery|华纳兄弟探索,华纳兄弟发现|
|Paramount Skydance|派拉蒙天舞,派拉蒙|
SPOT|Spotify|声田|Spotify
RDDT|Reddit|红迪网|Reddit
SNAP|Snap|色拉布|Snapchat
PINS|Pinterest|拼趣|Pinterest
APP|AppLovin||AppLovin
TTD|The Trade Desk|萃弈|The Trade Desk
UBER|Uber|优步|Uber
LYFT|Lyft|来福车|Lyft
ABNB|Airbnb|爱彼迎|Airbnb
BKNG|Booking Holdings|缤客|Booking Holdings
EXPE|Expedia|亿客行|Expedia
DASH|DoorDash||DoorDash
EBAY|eBay|易贝/莱/交,亿贝|eBay
ETSY|Etsy||Etsy
CVNA|Carvana||Carvana
CRWV|CoreWeave||CoreWeave
NBIS|Nebius||Nebius
VRT|Vertiv|维谛技术,维谛|Vertiv
ANET|Arista Networks|阿里斯塔网络,阿里斯塔|Arista Networks
WDC|Western Digital|西部数据/中/|
SNDK|Sandisk|闪迪|Sandisk
STX|Seagate|希捷科技,希捷|
CLS|Celestica|天弘科技|Celestica
FLEX|Flex|伟创力|
GLW|Corning|康宁/静/安健|
COHR|Coherent|~相干公司|
LITE|Lumentum||Lumentum
CIEN|Ciena||Ciena
NOK|Nokia|诺基亚|
ERIC|Ericsson|爱立信|
SONY|Sony|索尼/娅/|
IONQ|IonQ||IonQ
RGTI|Rigetti||Rigetti Computing,Rigetti
QBTS|D-Wave Quantum||D-Wave Quantum,D-Wave
ASTS|AST SpaceMobile||AST SpaceMobile
RKLB|Rocket Lab|火箭实验室|Rocket Lab
COIN|Coinbase||Coinbase Global,Coinbase
HOOD|Robinhood|罗宾汉|Robinhood Markets,Robinhood
MSTR|Strategy|微策略|MicroStrategy
MARA|MARA Holdings|马拉松数字|MARA Holdings
RIOT|Riot Platforms||Riot Platforms
CLSK|CleanSpark||CleanSpark
CRCL|Circle||Circle Internet Group,Circle Internet
GLXY|Galaxy Digital|银河数字|Galaxy Digital
BMNR|BitMine||BitMine Immersion Technologies,BitMine Immersion,BitMine
XYZ|Block|~Block公司|
PYPL|PayPal|贝宝|PayPal
SOFI|SoFi||SoFi Technologies,SoFi
AFRM|Affirm||Affirm Holdings
UPST|Upstart||Upstart Holdings
V|Visa|维萨,威士国际|
MA|Mastercard|万事达卡,万事达|Mastercard
AXP|American Express|美国运通|
JPM|JPMorgan Chase|摩根大通,小摩/擦托/|JPMorgan
BAC|Bank of America|美国银行,美银证券,美银美林,美银/行/欧|
C|Citigroup|花旗集团,花旗银行,花旗/参|
WFC|Wells Fargo|富国银行|
GS|Goldman Sachs|高盛|
MS|Morgan Stanley|摩根士丹利,大摩/擦托/|
SCHW|Charles Schwab|嘉信理财,嘉信集团|
BLK|BlackRock|贝莱德|BlackRock
BXMT|Blackstone Mortgage Trust|黑石抵押贷款信托|
BX|Blackstone|黑石集团,黑石/头|
KKR|KKR||
APO|Apollo Global Management|阿波罗全球管理,阿波罗全球|Apollo Global Management
CG|Carlyle|凯雷集团,凯雷投资,凯雷|
ARES|Ares Management|战神资本,阿瑞斯管理|Ares Management
USB|U.S. Bancorp|美国合众银行,合众银行|
PNC|PNC|PNC金融|
COF|Capital One|第一资本金融,第一资本/主市/|
BNY/BK|BNY|纽约梅隆银行,纽银梅隆|BNY Mellon
STT|State Street|道富集团,道富银行,道富环球|
ICE|Intercontinental Exchange|洲际交易所|
CME|CME Group|芝商所,芝加哥商品交易所集团,芝加哥商业交易所集团|CME Group
CBOE|Cboe|芝加哥期权交易所|Cboe Global Markets
SPGI|S&P Global|标普全球|
MCO|Moody's|穆迪|
MSCI|MSCI|明晟|
BRK.B/BRK.A|Berkshire Hathaway|伯克希尔·哈撒韦,伯克希尔哈撒韦,伯克希尔|Berkshire Hathaway
AIG|AIG|美国国际集团|
MET|MetLife|大都会人寿|
PRU|Prudential Financial|保德信金融,保德信|
PGR|Progressive|前进保险|
ALL|Allstate|好事达保险,好事达|
UNH|UnitedHealth|联合健康集团,联合健康|
CVS|CVS Health|CVS健康|CVS Health
CI|Cigna|信诺集团,信诺/言/诚守|
HUM|Humana|哈门那|
ELV|Elevance Health|Elevance健康|Elevance Health
LLY|Eli Lilly|礼来公司,礼来/拜我访/赔送典行敬|
NVO|Novo Nordisk|诺和诺德|
PFE|Pfizer|辉瑞|
MRNA|Moderna|莫德纳|Moderna
BNTX|BioNTech|拜恩泰科|BioNTech
JNJ|Johnson & Johnson|强生/活命存产态长育意物机涯成/坚顽增加|
MRK|Merck|默沙东|
ABBV|AbbVie|艾伯维|AbbVie
BMY|Bristol Myers Squibb|百时美施贵宝|
AMGN|Amgen|安进公司,安进/入驻行一程城军场度/公平西延长保治|
GILD|Gilead|吉利德科学,吉利德|
REGN|Regeneron|再生元制药,再生元|
VRTX|Vertex|福泰制药|
BIIB|Biogen|渤健|
ABT|Abbott|雅培|
MDT|Medtronic|美敦力|
TMO|Thermo Fisher|赛默飞世尔,赛默飞|
DHR|Danaher|丹纳赫|
ISRG|Intuitive Surgical|直觉外科|
BSX|Boston Scientific|波士顿科学|
SYK|Stryker|史赛克|
AZN|AstraZeneca|阿斯利康|
NVS|Novartis|诺华/为/承|
SNY|Sanofi|赛诺菲|
GSK|GSK|葛兰素史克|
TAK|Takeda|武田制药,武田药品|
TEVA|Teva|梯瓦制药,梯瓦|
HIMS|Hims & Hers||Hims & Hers Health,Hims & Hers
WMT|Walmart|沃尔玛|
COST|Costco|开市客,好市多|Costco
TGT|Target|塔吉特|
HD|Home Depot|家得宝|
LOW|Lowe's|劳氏/船/|
KR|Kroger|克罗格|
ACI|Albertsons|艾伯森|
DG|Dollar General|达乐/美/|
DLTR|Dollar Tree|美元树|
BBY|Best Buy|百思买|
M|Macy's|梅西百货|
KSS|Kohl's|科尔士百货,科尔百货|
GAP|Gap|盖璞|
TJX|TJX|TJX公司|
ROST|Ross Stores|罗斯百货|
LULU|Lululemon|露露乐檬|Lululemon
NKE|Nike|耐克|
RL|Ralph Lauren|拉夫劳伦|
TPR|Tapestry|泰佩思琦|
EL|Estée Lauder|雅诗兰黛|
PG|Procter & Gamble|宝洁|
KO|Coca-Cola|可口可乐|
PEP|PepsiCo|百事公司,百事可乐,百事/通不没皆可/|
MCD|McDonald's|麦当劳|
SBUX|Starbucks|星巴克|
CMG|Chipotle|奇波雷墨西哥烧烤,奇波雷|Chipotle
YUM|Yum! Brands|百胜餐饮集团,百胜餐饮|
YUMC|Yum China|百胜中国|
DPZ|Domino's|达美乐|
KHC|Kraft Heinz|卡夫亨氏|
MDLZ|Mondelez|亿滋国际,亿滋|
GIS|General Mills|通用磨坊|
HSY|Hershey|好时公司,好时/候机刻期段光间节/看利向友良美更恰正最较大偏刚|
TSN|Tyson Foods|泰森食品|
PM|Philip Morris International|菲利普莫里斯国际,菲利普·莫里斯国际,菲莫国际|
MO|Altria|奥驰亚|
BTI|British American Tobacco|英美烟草|
DEO|Diageo|帝亚吉欧|
BUD|Anheuser-Busch InBev|百威英博|
UL|Unilever|联合利华|
CL|Colgate-Palmolive|高露洁棕榄,高露洁|
KMB|Kimberly-Clark|金佰利|
F|Ford|福特汽车,福特/总/哈克斯维拉劳兰桑|
GM|General Motors|通用汽车|
STLA|Stellantis|斯泰兰蒂斯,斯特兰蒂斯|Stellantis
TM|Toyota|丰田汽车,丰田/章/|
HMC|Honda|本田汽车,本田/宗圭/|
RIVN|Rivian||Rivian
LCID|Lucid|~路西德|Lucid Group,Lucid Motors
PSNY|Polestar|极星汽车,极星|Polestar
RACE|Ferrari|法拉利|
APTV|Aptiv|安波福|
QS|QuantumScape||QuantumScape
CHPT|ChargePoint||ChargePoint
BA|Boeing|波音|
LMT|Lockheed Martin|洛克希德·马丁,洛克希德马丁|
RTX|RTX|雷神技术,雷神公司|
NOC|Northrop Grumman|诺斯罗普·格鲁曼,诺斯罗普格鲁曼|
GD|General Dynamics|通用动力|
GE|GE Aerospace|通用电气航空航天,通用电气航空,GE航空航天,通用电气|GE Aerospace
GEHC|GE HealthCare|通用电气医疗,GE医疗|
GEV|GE Vernova||GE Vernova
HON|Honeywell|霍尼韦尔|
MMM|3M||
CAT|Caterpillar|卡特彼勒|
DE|Deere|迪尔公司,约翰迪尔,约翰·迪尔|
UPS|UPS|联合包裹服务,联合包裹|
FDX|FedEx|联邦快递|
DAL|Delta Air Lines|达美航空|
UAL|United Airlines|美国联合航空,联合航空//国,美联航|
AAL|American Airlines|美国航空/业航管监协安/|
LUV|Southwest Airlines|西南航空|
JBLU|JetBlue|捷蓝航空|
CCL|Carnival|嘉年华邮轮,嘉年华集团|
RCL|Royal Caribbean|皇家加勒比邮轮,皇家加勒比|
MAR|Marriott|万豪国际,万豪|
HLT|Hilton|希尔顿|
LVS|Las Vegas Sands|拉斯维加斯金沙集团,拉斯维加斯金沙|
MGM|MGM Resorts|美高梅度假村,美高梅国际|
WYNN|Wynn Resorts|永利度假村|
XOM|ExxonMobil|埃克森美孚|
CVX|Chevron|雪佛龙|
COP|ConocoPhillips|康菲石油,康菲|
OXY|Occidental Petroleum|西方石油|
SLB|SLB|斯伦贝谢|
HAL|Halliburton|哈里伯顿|
BP|BP|英国石油公司,英国石油|
SHEL|Shell|壳牌|
TTE|TotalEnergies|道达尔能源,道达尔|TotalEnergies
EQNR|Equinor|挪威国家石油|Equinor
NEE|NextEra Energy|新纪元能源|NextEra Energy
CEG|Constellation Energy|星座能源|Constellation Energy
VST|Vistra||Vistra
DUK|Duke Energy|杜克能源|
SO|Southern Company|南方电力公司|
OKLO|Oklo||Oklo
SMR|NuScale Power||NuScale Power,NuScale
CCJ|Cameco|卡梅科|Cameco
FSLR|First Solar|第一太阳能|First Solar
ENPH|Enphase||Enphase Energy,Enphase
PLUG|Plug Power|普拉格能源|Plug Power
BE|Bloom Energy||Bloom Energy
FCX|Freeport-McMoRan|自由港麦克莫兰|
NEM|Newmont|纽蒙特|
B/GOLD|Barrick|巴里克黄金,巴里克矿业|
AA|Alcoa|美国铝业|
NUE|Nucor|纽柯钢铁|
CLF|Cleveland-Cliffs|克利夫兰-克里夫斯|Cleveland-Cliffs
RIO|Rio Tinto|力拓/展宽荒/努大着|
BHP|BHP|必和必拓|
VALE|Vale|淡水河谷|
MP|MP Materials||MP Materials
USAR|USA Rare Earth|美国稀土公司|USA Rare Earth
ALB|Albemarle|雅保公司,雅保|
DOW|Dow|陶氏化学,陶氏|
DD|DuPont|杜邦/分/|
LIN|Linde|林德集团|
SHW|Sherwin-Williams|宣伟|
T|AT&T|美国电话电报公司,美国电话电报|AT&T
VZ|Verizon|威瑞森|Verizon
TMUS|T-Mobile US|德国电信美国公司|T-Mobile US
AMT|American Tower|美国电塔|
PLD|Prologis|安博公司|Prologis
EQIX|Equinix||Equinix
SPG|Simon Property|西蒙地产|
O|Realty Income||Realty Income
Z|Zillow||Zillow
OPEN|Opendoor||Opendoor Technologies,Opendoor
RKT|Rocket Companies||Rocket Companies
LEN|Lennar|莱纳房产,莱纳建筑|
DHI|D.R. Horton|霍顿房屋|D.R. Horton
DJT|Trump Media|特朗普媒体科技集团,特朗普媒体科技,特朗普媒体|Trump Media & Technology Group
GME|GameStop|游戏驿站|GameStop
AMC|AMC|AMC院线|
LYV|Live Nation||Live Nation
PTON|Peloton||Peloton
CHWY|Chewy||Chewy
W|Wayfair||Wayfair
ACN|Accenture|埃森哲|
RELX|RELX|励讯集团|
NWSA|News Corp|新闻集团|
NYT|New York Times|纽约时报公司|
DUOL|Duolingo|多邻国|Duolingo
CHTR|Charter|特许通讯|
WM|WM|美国废物管理公司|
BABA|Alibaba|阿里巴巴,阿里/亚山斯郎木安扎萨夫耶地里格娜雷埃纳多/|
PDD|PDD|拼多多|PDD Holdings
JD|JD.com|京东/城部南北方边侧郊西/北南东|JD.com
BIDU|Baidu|百度//几数|
NTES|NetEase|网易//上|
TCOM|Trip.com|携程|Trip.com Group
BILI|Bilibili|哔哩哔哩|Bilibili
NIO|Nio|蔚来/的/|
XPEV|XPeng|小鹏汽车,小鹏|
LI|Li Auto|理想汽车|
TME|Tencent Music|腾讯音乐娱乐,腾讯音乐|
BEKE|KE Holdings|贝壳找房|
FUTU|Futu|富途控股,富途|
TIGR|UP Fintech|老虎证券|
ZTO|ZTO Express|中通快递|
TAL|TAL Education|好未来教育,好未来/的/美更友看向创|
EDU|New Oriental|新东方|
MNSO|Miniso|名创优品|
HTHT|H World|华住集团,华住//中|
VIPS|Vipshop|唯品会|
WB|Weibo|微博公司|
|Zeekr|极氪|
PONY|Pony.ai|小马智行|Pony.ai
WRD|WeRide|文远知行|WeRide
HSAI|Hesai|禾赛科技,禾赛|
|Luckin Coffee|瑞幸咖啡,瑞幸|
GRAB|Grab|~Grab控股|Grab Holdings
SE|Sea Limited|冬海集团|Sea Limited
CPNG|Coupang|酷澎|Coupang
MELI|MercadoLibre|美客多|MercadoLibre
NU|Nu Holdings||Nu Holdings,Nubank
INFY|Infosys|印孚瑟斯|Infosys
SAP|SAP|思爱普|
UBS|UBS|瑞银集团,瑞银|
DB|Deutsche Bank|德意志银行,德银|
HSBC|HSBC|汇丰控股,汇丰银行,汇丰|
BCS|Barclays|巴克莱银行,巴克莱|
SAN|Santander|桑坦德银行,桑坦德|
ING|ING|荷兰国际集团|
MUFG|MUFG|三菱日联金融集团,三菱日联|
NMR|Nomura|野村控股,野村证券,野村|
RY|Royal Bank of Canada|加拿大皇家银行|
TD|TD Bank|道明银行,多伦多道明银行|
BMO|BMO|蒙特利尔银行|
BNS|Scotiabank|丰业银行|
CM|CIBC|加拿大帝国商业银行|
ENB|Enbridge|安桥公司|Enbridge
CNI|Canadian National Railway|加拿大国家铁路|
CP|CPKC|加拿大太平洋堪萨斯城铁路|
SU|Suncor|森科能源|
BN|Brookfield|布鲁克菲尔德|
SPCX|SpaceX|太空探索技术公司,太空探索技术|SpaceX
ANT|Anthropic||Anthropic
|Samsung|三星电子,三星/级堆/|
SKHY|SK Hynix|SK海力士,海力士|
|Huawei|华为/何/中升|
|Tencent|腾讯控股,腾讯|
|ByteDance|字节跳动|
|BYD|比亚迪|
|Xiaomi|小米集团,小米/粥椒饭辣面/|
|CATL|宁德时代|
|Meituan|美团/队体结圆/欧中|
|SMIC|中芯国际|
|CXMT|长鑫存储|
|YMTC|长江存储|
|Foxconn|富士康,鸿海精密|
|MediaTek|联发科|
|Lenovo|联想集团,联想/到起力翩为丰出/人以地被易会让我你他|
|SoftBank|软银集团,软银|
|Nintendo|任天堂|
|Hyundai|现代汽车/工业业制产技化/|
|Volkswagen|大众汽车,大众集团|
|BMW|宝马|
|Mercedes-Benz|梅赛德斯-奔驰,奔驰/在着而/|
|Airbus|空中客车,空客|
|Siemens|西门子|
|Nestlé|雀巢|
|LVMH|路威酩轩|
|Saudi Aramco|沙特阿美|
|Glencore|嘉能可|
|Binance|币安/全/|
|Ant Group|蚂蚁集团|
|Pop Mart|泡泡玛特|
|Citadel Securities|城堡证券|
|Vanguard|先锋领航|
|Fidelity|富达投资|
|PwC|普华永道|
|Deloitte|德勤|
|KPMG|毕马威|
CBRS|Cerebras||Cerebras
FIG|Figma||Figma
KLAR|Klarna||Klarna
CHYM|Chime||Chime Financial
FLY|Firefly Aerospace|萤火虫航空航天,萤火虫太空|Firefly Aerospace
WMG|Warner Music|华纳音乐|
KDP|Keurig Dr Pepper||Keurig Dr Pepper
HRB|H&R Block||H&R Block
LIST;
